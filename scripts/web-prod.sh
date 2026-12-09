#!/usr/bin/env bash
# web-prod.sh — Nghiệm thu web ở chế độ prod trong MỘT lệnh (FIX-083).
# Chạy từ thư mục gốc dự án (hoặc bất cứ đâu — script tự về gốc):
#   bash scripts/web-prod.sh
# Việc script làm: ghim WEB_MODE=prod vào .env gốc nếu thiếu → pull nhánh
# hiện tại → build image web kèm tem commit HEAD → khởi động → đọc tem
# tại /build-info.json đối chiếu commit vừa build, khớp mới báo sẵn sàng.
set -euo pipefail
cd "$(dirname "$0")/.."

# 1. Ghim WEB_MODE=prod vào .env ở thư mục gốc (thiếu file hoặc thiếu dòng
#    là web rơi về dev — ca đã gặp thật trên Windows ngày 2026-12-08).
if ! grep -q '^WEB_MODE=prod' .env 2>/dev/null; then
  printf '\nWEB_MODE=prod\n' >> .env
  echo 'Da ghim WEB_MODE=prod vao file .env o thu muc goc.'
fi

# 2. Pull nhánh hiện tại và lấy mã commit HEAD.
echo "Dang pull nhanh $(git branch --show-current) ..."
git pull
SHA=$(git rev-parse --short HEAD)
echo "Commit se nghiem thu: $SHA"

# 3. Build image web kèm tem + khởi động.
export BUILD_SHA="$SHA"
export BUILD_TIME="$(date -u +%Y-%m-%dT%H:%M:%SZ)"
export WEB_MODE=prod
docker compose build web
docker compose up -d web

# 4. Chờ tem khớp commit (tối đa ~3 phút). Cổng web ở máy Ubuntu là 3100
#    (override local); Windows là 3000 — thử cả hai.
echo 'Dang cho web khoi dong va doi chieu tem build ...'
for _ in $(seq 1 60); do
  for PORT in 3000 3100; do
    SERVED=$(curl -s "http://localhost:${PORT}/build-info.json" 2>/dev/null | grep -o '"sha":"[^"]*"' | cut -d'"' -f4 || true)
    if [ "$SERVED" = "$SHA" ]; then
      echo "SAN SANG NGHIEM THU — web dang chay dung commit $SHA. Mo http://localhost:${PORT}"
      exit 0
    fi
  done
  sleep 3
done
echo "Het thoi gian cho: tem build khong khop commit $SHA. Kiem tra: docker compose logs web --tail 30" >&2
exit 1
