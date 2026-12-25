# syntax=docker/dockerfile:1
#
# Minimal multi-stage image for the Next.js CAS sample.
#
# This sample depends on the PUBLISHED npm package
# "@cas-system/nextjs-cas-client" (a normal registry dependency in
# package.json), so the build context only needs to contain the example
# itself. Build from either the repo's one-system/ root or this directory:
#
#   docker build -f examples/nextjs/Dockerfile -t cas-nextjs-sample one-system/
#   # (run from the directory that CONTAINS one-system/, or adjust paths)
#
# ...or from inside one-system/:
#   docker build -f examples/nextjs/Dockerfile -t cas-nextjs-sample .
#
# Then run (pass your env, mapping container 9108 to host 9108):
#   docker run --rm -p 9108:9108 --env-file examples/nextjs/.env.local cas-nextjs-sample

# ---- deps + build -----------------------------------------------------------
FROM node:24-alpine AS builder
WORKDIR /build

# better-sqlite3 is a native addon — compiling it from source during
# `npm install` needs python3 + a C/C++ toolchain on Alpine.
RUN apk add --no-cache python3 make g++

# Copy the example app.
COPY examples/nextjs ./examples/nextjs

WORKDIR /build/examples/nextjs
RUN npm install

# Next.js writes the NEXT_PUBLIC_* values into the JavaScript for the browser, so
# they must be the public addresses. docker-compose.yml sets them; by hand:
#   docker build --build-arg NEXT_PUBLIC_CAS_PUBLIC_URL=https://sso.example.com ...
ARG NEXT_PUBLIC_CAS_PUBLIC_URL=http://localhost:8000
ARG NEXT_PUBLIC_CAS_CLIENT_ID=nextjs-sample
ARG NEXT_PUBLIC_CAS_CALLBACK_URL=http://localhost:9108/api/cas/callback
ENV NEXT_PUBLIC_CAS_PUBLIC_URL=$NEXT_PUBLIC_CAS_PUBLIC_URL \
    NEXT_PUBLIC_CAS_CLIENT_ID=$NEXT_PUBLIC_CAS_CLIENT_ID \
    NEXT_PUBLIC_CAS_CALLBACK_URL=$NEXT_PUBLIC_CAS_CALLBACK_URL

# The build creates the CAS client, which needs some values, but contacts no
# server. The container gets the real ones when it starts.
RUN CAS_SERVER_URL=http://build.invalid CAS_CLIENT_ID=build CAS_CLIENT_SECRET=build \
    npm run build

# ---- runtime ----------------------------------------------------------------
FROM node:24-alpine AS runner
WORKDIR /app
ENV NODE_ENV=production
ENV PORT=9108
ENV HOSTNAME=0.0.0.0

# Pass CAS_SERVER_URL, CAS_PUBLIC_URL, CAS_CLIENT_ID, CAS_CLIENT_SECRET and
# CAS_CALLBACK_URL when you start the container. They have no defaults here,
# because a secret in this file would be public.

# Local user store (SQLite). The DB file is created on first startup at this
# path, which lives in a writable directory we provision below. Mount a volume
# here to persist accounts across container restarts.
ENV APP_DB_PATH=/app/data/app.db

# libstdc++ is needed by the better-sqlite3 native addon at runtime.
RUN apk add --no-cache libstdc++

# Next.js "standalone" output bundles only what is needed to run.
# outputFileTracingRoot is pinned to the app dir, so the layout is flat:
#   .next/standalone/server.js  +  .next/standalone/.next/static
# The standalone trace also brings in better-sqlite3 (incl. its native .node).
COPY --from=builder /build/examples/nextjs/.next/standalone ./
COPY --from=builder /build/examples/nextjs/.next/static ./.next/static
COPY --from=builder /build/examples/nextjs/public ./public
COPY --from=builder /build/examples/nextjs/start.mjs ./start.mjs

# Writable data dir for the SQLite file. `node` is the non-root user that the
# official node:alpine image ships; make sure it can write the DB at runtime.
RUN mkdir -p /app/data && chown -R node:node /app/data
USER node
VOLUME ["/app/data"]

EXPOSE 9108
CMD ["node", "start.mjs"]
