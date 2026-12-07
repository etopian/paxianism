#!/bin/sh
# Build (and optionally push) the images of the application.
#
# Two images, both without application code -- the project is
# bind-mounted at run time:
#
#   paxianism/app     php-fpm + nginx + supervisord + ffmpeg   (live)
#   paxianism/build   the same image + Composer + Node.js      (one-shot)
#
# `docker compose up --build` builds both by itself; this script is for
# building (and pushing) them by hand.
#
#   ./build.sh                 build both images with PHP 8.5
#   ./build.sh 8.4             build with another PHP version
#   ./build.sh 8.5 myrepo/app  build and tag as myrepo/app + myrepo/build
#   PUSH=1 ./build.sh 8.5 myrepo/app   ... and push them

set -e

PHP_VERSION="${1:-8.5}"
IMAGE="${2:-paxianism/app}"
BUILD_IMAGE="${IMAGE%-app}-build"
[ "${BUILD_IMAGE}" = "${IMAGE}" ] && BUILD_IMAGE="${IMAGE}-build"

echo "Building ${IMAGE}:latest with PHP ${PHP_VERSION} ..."
docker buildx build \
    --pull \
    --platform linux/amd64 \
    --build-arg "PHP_VERSION=${PHP_VERSION}" \
    --tag "${IMAGE}:latest" \
    --load \
    .

echo "Built ${IMAGE}:latest"

echo "Building ${BUILD_IMAGE}:latest on top of ${IMAGE}:latest ..."
docker buildx build \
    --platform linux/amd64 \
    --build-arg "BASE_IMAGE=${IMAGE}:latest" \
    --tag "${BUILD_IMAGE}:latest" \
    --load \
    -f Dockerfile.build \
    .

echo "Built ${BUILD_IMAGE}:latest"

if [ "${PUSH:-0}" = "1" ]; then
    echo "Pushing ${IMAGE}:latest and ${BUILD_IMAGE}:latest ..."
    docker push "${IMAGE}:latest"
    docker push "${BUILD_IMAGE}:latest"
    echo "Pushed."
fi
