#!/bin/sh
# Runs on every container start, BEFORE the image's Laravel automations (50-laravel-automations.sh).
# The serversideup entrypoint SOURCES this file: never use `exit` in here.

_app_dir="${APP_BASE_DIR:-/var/www/html}"

# A fresh volume mounted over ./storage is empty: recreate what Laravel needs.
mkdir -p \
    "$_app_dir/storage/app/private" \
    "$_app_dir/storage/app/public" \
    "$_app_dir/storage/framework/cache/data" \
    "$_app_dir/storage/framework/sessions" \
    "$_app_dir/storage/framework/views" \
    "$_app_dir/storage/logs"

unset _app_dir
