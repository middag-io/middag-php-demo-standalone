#!/usr/bin/env bash
# SPDX-License-Identifier: Apache-2.0
# SPDX-FileCopyrightText: 2026 MIDDAG
#
# Usage: wordpress-web-servers.sh start|stop
#
# Serves the WordPress site of WORDPRESS_DIR (built by wordpress-e2e-site.sh)
# behind two real web servers, beside the php -S of the E2E suite, for
# tests/Shells/WordPress/StoreDirectUrlTest:
#
#   apache  http://127.0.0.1:8081  php:8.3-apache, mod_rewrite and
#           mod_headers on, AllowOverride All on the site (as WordPress asks),
#           so it reads the deny files of the adapter's directories;
#   nginx   http://127.0.0.1:8082  nginx in front of php:8.3-fpm, with the
#           rules of docs/wordpress-nginx.conf before the PHP location.
#
# The containers share the host network (the site's database is on
# 127.0.0.1) and run the web server and PHP as the user that owns the site's
# files, so a file of the protected store (0640 in a 0750 directory) is
# readable to them and a refusal comes from the deny rule, not from the file
# modes. `start` waits until both answer wp-login.php and prints the value
# of WORDPRESS_WEB_SERVERS; `stop` removes the containers.
#
# Environment: WORDPRESS_DIR; WEB_SERVERS_PREFIX (default demo-web-servers),
# the prefix of the container names.
set -euo pipefail

readonly APACHE_IMAGE='public.ecr.aws/docker/library/php:8.3-apache'
readonly FPM_IMAGE='public.ecr.aws/docker/library/php:8.3-fpm'
readonly NGINX_IMAGE='public.ecr.aws/docker/library/nginx:1.27'
readonly APACHE_PORT=8081
readonly NGINX_PORT=8082
readonly FPM_PORT=9123
# Where the containers mount the site; the same path for nginx and php-fpm.
readonly DOCROOT=/srv/wordpress

prefix="${WEB_SERVERS_PREFIX:-demo-web-servers}"
here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
repo="$(cd "$here/../.." && pwd)"

die() {
  echo "wordpress-web-servers: $*" >&2
  exit 1
}

# A pull with retries: the public registry answers "rate exceeded" now and then.
pull() {
  for attempt in 1 2 3 4 5; do
    docker pull -q "$1" >/dev/null && return 0
    sleep $((attempt * 10))
  done
  die "cannot pull $1"
}

stop() {
  docker rm -f "$prefix-apache" "$prefix-fpm" "$prefix-nginx" >/dev/null 2>&1 || true
}

# A user and a group with the ids of the site's owner, for a container that
# names its worker user (Apache, php-fpm, nginx).
owner_script() {
  cat <<SH
set -e
getent group $gid >/dev/null || groupadd -o -g $gid siteowner
getent passwd $uid >/dev/null || useradd -o -u $uid -g $gid -M -s /usr/sbin/nologin siteowner
SH
}

start() {
  dir="${WORDPRESS_DIR:?}"
  [ -f "$dir/wp-load.php" ] || die "$dir is not a WordPress site"
  uid="$(stat -c %u "$dir/wp-load.php" 2>/dev/null || stat -f %u "$dir/wp-load.php")"
  gid="$(stat -c %g "$dir/wp-load.php" 2>/dev/null || stat -f %g "$dir/wp-load.php")"
  stop

  for image in "$APACHE_IMAGE" "$FPM_IMAGE" "$NGINX_IMAGE"; do
    pull "$image"
  done

  # Apache, its workers as the site's owner.
  docker run -d --name "$prefix-apache" --network host \
    -v "$dir:$DOCROOT" \
    "$APACHE_IMAGE" bash -c "
      $(owner_script)
      echo \"export APACHE_RUN_USER=\$(getent passwd $uid | cut -d: -f1) APACHE_RUN_GROUP=\$(getent group $gid | cut -d: -f1)\" >> /etc/apache2/envvars
      docker-php-ext-install mysqli >/dev/null
      sed -i 's/^Listen 80\$/Listen 127.0.0.1:$APACHE_PORT/' /etc/apache2/ports.conf
      sed -i 's/<VirtualHost \*:80>/<VirtualHost *:$APACHE_PORT>/' /etc/apache2/sites-enabled/000-default.conf
      sed -i 's#DocumentRoot .*#DocumentRoot $DOCROOT#' /etc/apache2/sites-enabled/000-default.conf
      printf '<Directory $DOCROOT>\n    Options FollowSymLinks\n    AllowOverride All\n    Require all granted\n</Directory>\n' > /etc/apache2/conf-enabled/wordpress.conf
      a2enmod rewrite headers >/dev/null
      exec apache2-foreground" >/dev/null

  # php-fpm for nginx, its pool as the site's owner.
  docker run -d --name "$prefix-fpm" --network host \
    -v "$dir:$DOCROOT" \
    "$FPM_IMAGE" bash -c "
      $(owner_script)
      docker-php-ext-install mysqli >/dev/null
      owner=\$(getent passwd $uid | cut -d: -f1)
      group=\$(getent group $gid | cut -d: -f1)
      sed -i \"s/^user = .*/user = \$owner/; s/^group = .*/group = \$group/\" /usr/local/etc/php-fpm.d/www.conf
      printf '[www]\nlisten = 127.0.0.1:$FPM_PORT\n' > /usr/local/etc/php-fpm.d/zzz-listen.conf
      exec php-fpm" >/dev/null

  # nginx, its workers as the site's owner, with the demo's rules.
  conf="$(mktemp)"
  cat >"$conf" <<NGINX
server {
    listen 127.0.0.1:$NGINX_PORT;
    root $DOCROOT;
    index index.php;

    include /etc/nginx/middag/wordpress-nginx.conf;

    location / {
        try_files \$uri \$uri/ /index.php?\$args;
    }

    location ~ \.php\$ {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME \$document_root\$fastcgi_script_name;
        fastcgi_pass 127.0.0.1:$FPM_PORT;
    }
}
NGINX
  chmod 0644 "$conf"
  docker run -d --name "$prefix-nginx" --network host \
    -v "$dir:$DOCROOT:ro" \
    -v "$conf:/etc/nginx/conf.d/default.conf:ro" \
    -v "$repo/docs/wordpress-nginx.conf:/etc/nginx/middag/wordpress-nginx.conf:ro" \
    "$NGINX_IMAGE" bash -c "
      $(owner_script)
      owner=\$(getent passwd $uid | cut -d: -f1)
      group=\$(getent group $gid | cut -d: -f1)
      sed -i \"s/^user .*/user \$owner \$group;/\" /etc/nginx/nginx.conf
      exec nginx -g 'daemon off;'" >/dev/null

  for server in "apache=http://127.0.0.1:$APACHE_PORT" "nginx=http://127.0.0.1:$NGINX_PORT"; do
    url="${server#*=}"
    for _ in $(seq 1 90); do
      [ "$(curl -s -o /dev/null -w '%{http_code}' "$url/wp-login.php")" = 200 ] && break
      sleep 2
    done
    if [ "$(curl -s -o /dev/null -w '%{http_code}' "$url/wp-login.php")" != 200 ]; then
      docker logs "$prefix-${server%%=*}" 2>&1 | tail -20 >&2
      die "${server%%=*} does not serve $url/wp-login.php"
    fi
    echo "${server%%=*} serves the site at $url" >&2
  done

  echo "apache=http://127.0.0.1:$APACHE_PORT,nginx=http://127.0.0.1:$NGINX_PORT"
}

case "${1:-}" in
  start) start ;;
  stop) stop ;;
  *) die "usage: wordpress-web-servers.sh start|stop" ;;
esac
