# nginx for docker-compose.yml, where PHP runs in a container of its own.
FROM nginx:stable-alpine
COPY nginx.conf /etc/nginx/nginx.conf
COPY default.conf /etc/nginx/conf.d/default.conf
RUN sed -i 's/127\.0\.0\.1:9000/php:9000/' /etc/nginx/conf.d/default.conf
