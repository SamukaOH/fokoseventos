#!/bin/sh
# Executa a cada start do container (Railway).
set -e

# 1) Garante UM ÚNICO MPM (corrige "More than one MPM loaded"):
#    remove event/worker e garante o prefork (exigido pelo mod_php).
rm -f /etc/apache2/mods-enabled/mpm_event.* /etc/apache2/mods-enabled/mpm_worker.* 2>/dev/null || true
if [ ! -e /etc/apache2/mods-enabled/mpm_prefork.load ]; then
  ln -sf /etc/apache2/mods-available/mpm_prefork.load /etc/apache2/mods-enabled/mpm_prefork.load
  [ -e /etc/apache2/mods-available/mpm_prefork.conf ] && ln -sf /etc/apache2/mods-available/mpm_prefork.conf /etc/apache2/mods-enabled/mpm_prefork.conf
fi
echo "[entrypoint] MPM ativo:" $(ls /etc/apache2/mods-enabled/ | grep -i mpm)

# 2) Apache escuta na porta que o Railway injeta ($PORT).
PORT="${PORT:-80}"
sed -ri "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf
echo "[entrypoint] Apache ouvindo na porta ${PORT}"

exec "$@"
