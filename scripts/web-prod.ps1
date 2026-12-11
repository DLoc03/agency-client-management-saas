# web-prod.ps1 - Nghiem thu web o che do prod trong MOT lenh (FIX-083).
# Chay tu thu muc goc du an (hoac bat cu dau - script tu ve goc):
#   powershell -ExecutionPolicy Bypass -File scripts\web-prod.ps1
# Viec script lam: ghim WEB_MODE=prod vao .env goc neu thieu -> pull nhanh
# hien tai -> build image web kem tem commit HEAD -> khoi dong -> doc tem
# tai /build-info.json doi chieu commit vua build, khop moi bao san sang.

$ErrorActionPreference = 'Stop'
Set-Location (Join-Path $PSScriptRoot '..')

# 1. Ghim WEB_MODE=prod vao .env o thu muc goc (thieu file hoac thieu dong
#    la web roi ve dev - ca da gap that tren Windows ngay 2026-12-08).
$hasPin = (Test-Path .env) -and (Select-String -Path .env -Pattern '^WEB_MODE=prod' -Quiet)
if (-not $hasPin) {
    Add-Content .env "`nWEB_MODE=prod"
    Write-Host 'Da ghim WEB_MODE=prod vao file .env o thu muc goc.'
}

# 2. Pull nhanh hien tai va lay ma commit HEAD.
$branch = git branch --show-current
Write-Host "Dang pull nhanh $branch ..."
git pull
if ($LASTEXITCODE -ne 0) { throw 'git pull that bai - kiem tra thay doi local chua commit.' }
$sha = (git rev-parse --short HEAD).Trim()
Write-Host "Commit se nghiem thu: $sha"

# 3. Build image web kem tem + khoi dong.
$env:BUILD_SHA = $sha
$env:BUILD_TIME = (Get-Date).ToUniversalTime().ToString('yyyy-MM-ddTHH:mm:ssZ')
docker compose build web
if ($LASTEXITCODE -ne 0) { throw 'docker compose build web that bai.' }
docker compose up -d web
if ($LASTEXITCODE -ne 0) { throw 'docker compose up -d web that bai.' }

# 4. Cho tem khop commit (toi da ~3 phut).
Write-Host 'Dang cho web khoi dong va doi chieu tem build ...'
for ($i = 0; $i -lt 60; $i++) {
    try {
        $info = Invoke-RestMethod -UseBasicParsing -TimeoutSec 5 'http://localhost:3000/build-info.json'
        if ($info.sha -eq $sha) {
            Write-Host "SAN SANG NGHIEM THU - web dang chay dung commit $sha (build luc $($info.builtAt)). Mo http://localhost:3000"
            exit 0
        }
        Write-Host "Tem dang la '$($info.sha)', chua khop '$sha' - cho tiep ..."
    } catch {
        # Web chua len hoac chua phai ban dong tem - cho tiep.
    }
    Start-Sleep -Seconds 3
}
throw "Het thoi gian cho: tem build khong khop commit $sha. Kiem tra: docker compose logs web --tail 30"
