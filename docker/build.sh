#!/bin/sh
# Build (and optionally push) the runtime image of the application.
#
# The image carries NO application code -- the project is bind-mounted
# at run time -- so this is a plain, fast build of php-fpm + nginx +
# supervisord + ffmpeg.
#
#   ./build.sh                 build paxianism/app:latest
#   ./build.sh 8.4             build with another PHP version
#   ./build.sh 8.5 myrepo/app  build and tag as myrepo/app:latest
#   PUSH=1 ./build.sh 8.5 myrepo/app   ... and push it

set -e

PHP_VERSION="${1:-8.5}"
IMAGE="${2:-paxianism/app}"

echo "Building ${IMAGE}:latest with PHP ${PHP_VERSION} ..."
docker buildx build \
    --pull \
    --platform linux/amd64 \
    --build-arg "PHP_VERSION=${PHP_VERSION}" \
    --tag "${IMAGE}:latest" \
    --load \
    .

echo "Built ${IMAGE}:latest"

if [ "${PUSH:-0}" = "1" ]; then
    echo "Pushing ${IMAGE}:latest ..."
    docker push "${IMAGE}:latest"
    echo "Pushed."
fi
