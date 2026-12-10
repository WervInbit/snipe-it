# Production Host Recovery

The site NUC at `10.10.10.249` runs Snipe-IT and Frigate behind one managed
Nginx edge. A failure or delayed start of Frigate must not prevent
`https://snipe.inbit/` from starting.

## Versioned host inputs

- `docker/production/site/edge-nginx-frigate.conf` is the reviewed site edge
  configuration installed as `/srv/frigate/edge-nginx.conf` and selected by
  `EDGE_NGINX_CONFIG`.
- `docker/production/site/frigate.service` is installed as
  `/etc/systemd/system/frigate.service`.
- `docker/production/site/snipeit-v1-production.service` is installed as
  `/etc/systemd/system/snipeit-v1-production.service`. It invokes the release
  validator through Bash so a copied file mode cannot disable host recovery.
- `scripts/production/validate-config.sh` is called directly by
  operators and should retain executable mode `0755` in the release archive.

The reusable default at `docker/production/edge-nginx.conf` intentionally
remains Snipe-IT-only. Do not copy the site-specific Frigate certificates or
configuration into that default.

## Recovery guarantees

The Frigate unit waits up to 120 seconds for `10.10.10.249` to exist on
`enp100s0` before Docker binds its RTSP port. A failed start is retried after 15
seconds. The shared edge resolves the `frigate` Docker hostname dynamically, so
Snipe-IT remains available when Frigate is stopped, missing or still starting.
During that interval, `frigate.inbit` may return HTTP 502 and recovers without
recreating the edge after Frigate rejoins `inbit-edge`.

## Read-only checks

```sh
systemctl is-active snipeit-v1-production frigate docker
systemctl show snipeit-v1-production frigate -p ActiveState -p SubState -p NRestarts
sudo docker ps --format 'table {{.Names}}\t{{.Status}}\t{{.Ports}}'
curl -kfsS https://snipe.inbit/health
curl -kfsS -o /dev/null https://frigate.inbit/
```

If the Snipe-IT unit reports `203/EXEC`, confirm the active release validator is
executable before restarting anything:

```sh
stat -c '%A %a %U:%G %n' /srv/snipeit-v1/current/scripts/production/validate-config.sh
```

Do not use a container restart as the permanent repair for a non-executable
release input. Correct the release mode so the next boot is also recoverable.

## Controlled recovery rehearsal

The safe dependency rehearsal stops only Frigate, confirms Snipe-IT health and
the edge stay up, then starts Frigate and verifies both hostnames. It does not
stop the database, Redis, application, queue or scheduler. A full NUC reboot is
a separate maintenance action and requires an explicit window.
