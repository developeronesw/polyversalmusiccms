#!/usr/bin/env python3
"""Print operator-reviewed Nginx or systemd configuration; never modify hosting services."""
import argparse
import importlib.util
import os
import re
import stat
from pathlib import Path

spec = importlib.util.spec_from_file_location('fresh', Path(__file__).with_name('install-fresh.py'))
fresh = importlib.util.module_from_spec(spec)
spec.loader.exec_module(fresh)

def endpoint(value):
    if re.fullmatch(r'unix:/[A-Za-z0-9_-][A-Za-z0-9_./-]*\.sock', value):
        p = Path(value[5:])
        if str(p) == value[5:] and all(x not in ('.','..') for x in p.parts):
            return value
    if re.fullmatch(r'127\.0\.0\.1:[0-9]{1,5}', value) and 1 <= int(value.split(':')[1]) <= 65535:
        return value
    raise ValueError('Use the site-specific Unix socket or IPv4 loopback PHP-FPM endpoint')

def nginx(root, fpm):
    return f"""# Insert inside the site's HTTPS server block; replace existing routing, do not duplicate.
root {root}/public;
index index.php;
client_max_body_size 90m;
location / {{ try_files $uri $uri/ /index.php?$query_string; }}
location = /index.php {{
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME $document_root/index.php;
    fastcgi_param HTTPS on;
    fastcgi_read_timeout 125s;
    fastcgi_pass {endpoint(fpm)};
}}
location ~ /\\. {{ return 404; }}
location ~ ^/(?:data|storage|vendor|bootstrap|bin|config|database|resources|routes|app)(?:/|$) {{ return 404; }}
location ~ \\.php(?:/|$) {{ return 404; }}
"""

def worker(root, user, php, name):
    if not re.fullmatch(r'[a-z][a-z0-9_-]{0,47}', name):
        raise ValueError('Invalid instance identifier')
    if not re.fullmatch(r'/[A-Za-z0-9_-][A-Za-z0-9_./-]*', php) or str(Path(php)) != php or '..' in Path(php).parts:
        raise ValueError('Use an absolute PHP CLI executable path')
    if not Path(php).is_file() or not os.access(php, os.X_OK):
        raise ValueError('PHP CLI executable unavailable')
    return f"""[Unit]
Description=Polyversal Music CMS worker ({name})
After=network.target
[Service]
Type=simple
User={user.pw_name}
Group={user.pw_gid}
WorkingDirectory={root}
ExecStart={php} artisan queue:work redis --queue=default --sleep=3 --tries=3 --timeout=90 --max-time=3600
Restart=always
RestartSec=5
TimeoutStopSec=120
UMask=0077
NoNewPrivileges=true
PrivateTmp=true
[Install]
WantedBy=multi-user.target
"""

def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('format', choices=['nginx','worker'])
    p.add_argument('--root', type=Path, required=True)
    p.add_argument('--service-user', required=True)
    p.add_argument('--fpm', help='Site-specific FastCGI endpoint, required for nginx')
    p.add_argument('--php', default='/usr/bin/php8.3')
    p.add_argument('--instance', default='music')
    args = p.parse_args()
    try:
        root, user = fresh.validate_layout(args.root, args.service_user)
        info = root.stat()
        if not stat.S_ISDIR(info.st_mode) or info.st_uid != 0 or info.st_mode & 0o022:
            raise ValueError('Application root must be operator-controlled')
        if not (root/'artisan').is_file() or not (root/'public/index.php').is_file():
            raise ValueError('Install a compiled package first')
        for rel in ('data','storage','bootstrap/cache'):
            d=root/rel
            info=d.stat()
            if d.is_symlink() or not stat.S_ISDIR(info.st_mode) or info.st_uid!=user.pw_uid or info.st_gid!=user.pw_gid or info.st_mode & 0o077:
                raise ValueError('Runtime directory ownership or permissions mismatch: '+rel)
        if args.format=='nginx':
            if not args.fpm:
                raise ValueError('--fpm is required for nginx')
            print(nginx(root,args.fpm),end='')
        else:
            print(worker(root,user,args.php,args.instance),end='')
    except (OSError,ValueError,RuntimeError) as exc:
        p.exit(1,'Configuration rejected: '+str(exc)+'\n')

if __name__=='__main__':
    main()
