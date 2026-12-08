# web-prod.ps1 — Nghiệm thu web ở chế độ prod trong MỘT lệnh (FIX-083).
# Chạy từ thư mục gốc dự án (hoặc bất cứ đâu — script tự về gốc):
#   powershell -ExecutionPolicy Bypass -File scripts\web-prod.ps1
# Việc script làm: ghim WEB_MODE=prod vào .env gốc nếu thiếu → pull nhánh
# hiện tại → build image web kèm tem commit HEAD → khởi động → đọc tem
# tại /build-info.json đối chiếu commit vừa build, khớp mới báo sẵn sàng.

$ErrorActionPreference = 'Stop'
Set-Location (Join-Path $PSScriptRoot '..')

# 1. Ghim WEB_MODE=prod vào .env ở thư mục gốc (thiếu file hoặc thiếu dòng
#    là web rơi về dev — ca đã gặp thật trên Windows ngày 2026-12-08).
$hasPin = (Test-Path .env) -and (Select-String -Path .env -Pattern '^WEB_MODE=prod' -Quiet)
if (-not $hasPin) {
    Add-Content .env "`nWEB_MODE=prod"
    Write-Host 'Da ghim WEB_MODE=prod vao file .env o thu muc goc.'
}

# 2. Pull nhánh hiện tại và lấy mã commit HEAD.
$branch = git branch --show-current
Write-Host "Dang pull nhanh $branch ..."
git pull
if ($LASTEXITCODE -ne 0) { throw 'git pull that bai — kiem tra thay doi local chua commit.' }
$sha = (git rev-parse --short HEAD).Trim()
Write-Host "Commit se nghiem thu: $sha"

# 3. Build image web kèm tem + khởi động.
$env:BUILD_SHA = $sha
$env:BUILD_TIME = (Get-Date).ToUniversalTime().ToString('yyyy-MM-ddTHH:mm:ssZ')
docker compose build web
if ($LASTEXITCODE -ne 0) { throw 'docker compose build web that bai.' }
docker compose up -d web
if ($LASTEXITCODE -ne 0) { throw 'docker compose up -d web that bai.' }

# 4. Chờ tem khớp commit (tối đa ~3 phút).
Write-Host 'Dang cho web khoi dong va doi chieu tem build ...'
for ($i = 0; $i -lt 60; $i++) {
    try {
        $info = Invoke-RestMethod -UseBasicParsing -TimeoutSec 5 'http://localhost:3000/build-info.json'
        if ($info.sha -eq $sha) {
            Write-Host "SAN SANG NGHIEM THU — web dang chay dung commit $sha (build luc $($info.builtAt)). Mo http://localhost:3000"
            exit 0
        }
        Write-Host "Tem dang la '$($info.sha)', chua khop '$sha' — cho tiep ..."
    } catch {
        # Web chưa lên hoặc chưa phải bản đóng tem — chờ tiếp.
    }
    Start-Sleep -Seconds 3
}
throw "Het thoi gian cho: tem build khong khop commit $sha. Kiem tra: docker compose logs web --tail 30"
