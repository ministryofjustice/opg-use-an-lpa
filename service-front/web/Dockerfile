FROM docker.io/node:24.23.0-alpine3.23@sha256:5628fc5dfc8988bba1d56977ef27a39c4d42e3f33f6cf59c207e19e1379c8b35 AS node

# Alpine 3.23's python3 package is older than the supported security baseline.
FROM python:3.15.2-alpine3.23@sha256:32f06114a111c2467804d06194c5584f16804a78cfaf427fb1fcbb0b3391d0f1

COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/bin/docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules

RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
  && ln -s ../lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx

RUN apk add --no-cache \
  chromium=149.0.7827.53-r0 \
  make=4.4.1-r3 \
  g++=15.2.0-r2 \
  nss=3.123.1-r0 \
  freetype=2.14.3-r0 \
  freetype-dev=2.14.3-r0 \
  harfbuzz=12.2.0-r0 \
  ca-certificates=20261020-r0 \
  font-freefont=20120503-r4

WORKDIR /web

ENTRYPOINT ["docker-entrypoint.sh"]
CMD ["node"]
