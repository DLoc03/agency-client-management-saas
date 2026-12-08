# Brewbase web — multi-stage image (Slice 4, FIX-082, DEC-037)
#
# Stages: base -> deps -> builder -> runner (final).
#
# The production app is built INTO the image at /srv/brewbase-web during
# `docker compose build web`; the compose `web` service serves it in
# WEB_MODE=prod with `pnpm --dir /srv/brewbase-web start`, so acceptance no
# longer deletes .next or waits for a build at container start.
#
# WEB_MODE=dev is unchanged: the bind-mounted source in /app runs
# `pnpm install && pnpm dev` with hot reload, exactly as before.
#
# Pinned versions match the repo (docs/STACK.md): Node 20 LTS, pnpm@10.0.0.
# The runner needs only .next + public + production dependencies at runtime:
# i18n messages are bundled into .next by the next-intl plugin (dynamic
# import in src/i18n/request.ts), so messages/ is not copied.

FROM node:20-alpine AS base
RUN corepack enable && corepack prepare pnpm@10 --activate
ENV NEXT_TELEMETRY_DISABLED=1
WORKDIR /app

FROM base AS deps
COPY package.json pnpm-lock.yaml ./
RUN pnpm install --frozen-lockfile

FROM base AS builder
# NEXT_PUBLIC_API_URL is baked into the bundle at build time (Next.js inlines
# NEXT_PUBLIC_* vars), so it must arrive here as a build ARG, not as a runtime
# env var. Default keeps the value docker-compose.yml currently sets. In the
# compose setup this value is only a fallback: the BFF routes read
# INTERNAL_API_URL (runtime, non-public) first — see src/lib/auth/api.ts.
ARG NEXT_PUBLIC_API_URL=http://localhost:8000/api/v1
# Build stamp (FIX-083): the commit + build time baked into the image as
# public/build-info.json, served at /build-info.json by the prod runner,
# so an acceptance run can prove WHICH code the container serves.
# scripts/web-prod.* pass the real values; a manual build stamps
# "unknown", which itself signals an unstamped build.
ARG BUILD_SHA=unknown
ARG BUILD_TIME=
COPY --from=deps /app/node_modules ./node_modules
COPY . .
RUN printf '{"sha":"%s","builtAt":"%s"}\n' "$BUILD_SHA" "$BUILD_TIME" > public/build-info.json
RUN pnpm build
# The webpack cache is build-time only and is ~95% of .next by size;
# dropping it keeps the runner image small without affecting `next start`.
RUN rm -rf .next/cache

FROM base AS runner
WORKDIR /srv/brewbase-web
COPY package.json pnpm-lock.yaml ./
RUN pnpm install --prod --frozen-lockfile
COPY --from=builder /app/.next ./.next
COPY --from=builder /app/public ./public
EXPOSE 3000
CMD ["pnpm", "start"]
