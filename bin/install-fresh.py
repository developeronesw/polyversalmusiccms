#!/usr/bin/env python3
"""Install a checksum-verified compiled candidate, never over an existing site."""
import argparse
import hashlib
import os
import pwd
import re
import shutil
import stat
import tempfile
import zipfile
from pathlib import Path

ROOT = Path('/var/www/polyversal')
MAX_ARCHIVE = 128 * 1024**2
MAX_EXPANDED = 512 * 1024**2
REQUIRED = {'index.php', 'artisan', 'VERSION', '.env.example',
            'vendor/autoload.php', 'public/index.php', 'public/build/manifest.json'}
TOP = {'index.php','artisan','VERSION','BUILD_COMMIT','README.md','.env.example','.htaccess',
       'composer.json','composer.lock','package.json','package-lock.json',
       'app','bootstrap','config','database','resources','routes','public',
       'vendor','bin','deploy','docs','data','storage'}

def unpack(archive, destination):
    seen = set()
    total = 0
    with zipfile.ZipFile(archive) as z:
        infos = z.infolist()
        if not infos or len(infos) > 40000:
            raise ValueError('Archive entry count invalid')
        for entry in infos:
            name = entry.filename.rstrip('/')
            parts = name.split('/')
            mode = stat.S_IFMT(entry.external_attr >> 16)
            if (not name or '\\' in name or entry.orig_filename != entry.filename
                    or any(part in ('', '.', '..') for part in parts)
                    or parts[0] not in TOP or name in seen
                    or mode not in (0, stat.S_IFDIR, stat.S_IFREG)
                    or entry.flag_bits & 1):
                raise ValueError('Unexpected or unsafe archive entry')
            seen.add(name)
            if any(part == '.env' or part in ('.git', 'node_modules') for part in parts):
                raise ValueError('Private or development state in archive')
            if parts[0] in ('data', 'storage') and not entry.is_dir() and parts[-1] != '.gitignore':
                raise ValueError('Unexpected private state in archive')
            if name == 'public/hot':
                raise ValueError('Development server marker in archive')
            total += entry.file_size
            if entry.file_size > 64 * 1024**2 or total > MAX_EXPANDED:
                raise ValueError('Archive expansion limit exceeded')
        if not REQUIRED <= seen:
            raise ValueError('Not a compiled installation package')
        for entry in infos:
            dest = destination / entry.filename
            if entry.is_dir():
                dest.mkdir(parents=True, exist_ok=True)
                continue
            dest.parent.mkdir(parents=True, exist_ok=True)
            with z.open(entry) as source, dest.open('xb') as output:
                shutil.copyfileobj(source, output, length=1024*1024)
            if dest.stat().st_size != entry.file_size:
                raise ValueError('Archive entry length mismatch')
    if not all((destination / item).is_file() for item in REQUIRED):
        raise ValueError('Required package file missing')
    version = (destination / 'VERSION').read_text().strip()
    if not re.fullmatch(r'\d+\.\d+\.\d+(?:-[A-Za-z0-9.]+)?', version):
        raise ValueError('Invalid version')
    marker = destination / 'BUILD_COMMIT'
    if marker.exists():
        if not marker.is_file() or marker.stat().st_size > 128 or not re.fullmatch(r'[a-f0-9]{40}', marker.read_text().strip()):
            raise ValueError('Invalid build commit marker')
    return version

def validate_layout(root, service_user):
    """Only install beneath operator-controlled directories, never a tenant-writable ancestor."""
    root = Path(root)
    if (not root.is_absolute() or root == Path('/') or
            any(not re.fullmatch(r'[A-Za-z0-9_-][A-Za-z0-9_.-]*', part) for part in root.parts[1:])):
        raise ValueError('Choose an absolute installation path with safe directory names')
    if root.resolve() != root:
        raise PermissionError('Installation path must not traverse symlinks')
    for parent in root.parents:
        info = parent.stat()
        if (not stat.S_ISDIR(info.st_mode) or info.st_uid != 0 or
                info.st_mode & 0o022 or not info.st_mode & 0o001):
            raise PermissionError('Every installation ancestor must be root-owned, non-writable by tenants and traversable')
    if not re.fullmatch(r'[a-z_][a-z0-9_-]*', service_user):
        raise ValueError('Invalid service user name')
    try:
        user = pwd.getpwnam(service_user)
    except KeyError:
        raise ValueError('Create the dedicated PHP service account before installation') from None
    if user.pw_uid == 0 or user.pw_gid == 0:
        raise PermissionError('Privileged PHP service accounts are forbidden')
    return root, user

def install(archive, digest, root=ROOT, service_user='www-data'):
    if os.geteuid() != 0:
        raise PermissionError('Run as root on a dedicated fresh installation')
    if not re.fullmatch(r'[a-f0-9]{64}', digest):
        raise ValueError('Supply the trusted SHA-256 hex digest')
    root, user = validate_layout(root, service_user)
    if os.path.lexists(root):
        raise FileExistsError('Installation path already exists; refusing overwrite')
    parent = root.parent
    with tempfile.TemporaryDirectory(prefix='.polyversal-install-', dir=parent) as workspace:
        work = Path(workspace)
        copied = work / 'candidate.zip'
        with open(archive, 'rb') as source, copied.open('xb') as output:
            if not stat.S_ISREG(os.fstat(source.fileno()).st_mode):
                raise ValueError('Archive must be a regular file')
            remaining = MAX_ARCHIVE
            while True:
                chunk = source.read(min(1024*1024, remaining+1))
                if not chunk:
                    break
                remaining -= len(chunk)
                if remaining < 0:
                    raise ValueError('Archive size limit exceeded')
                output.write(chunk)
        with copied.open('rb') as source:
            if hashlib.file_digest(source, 'sha256').hexdigest() != digest:
                raise ValueError('Checksum mismatch')
        stage = work / 'site'
        stage.mkdir()
        version = unpack(copied, stage)
        for path in [stage, *stage.rglob('*')]:
            os.chown(path, 0, 0)
            path.chmod(0o755 if path.is_dir() else 0o644)
        for rel in ('data', 'storage', 'bootstrap/cache'):
            directory = stage / rel
            directory.mkdir(parents=True, exist_ok=True)
            for path in [directory, *directory.rglob('*')]:
                os.chown(path, user.pw_uid, user.pw_gid)
                path.chmod(0o700 if path.is_dir() else 0o600)
        # Exclusive directory creation prevents overwriting a concurrently installed site.
        # Move children only into our new empty directory; never remove an existing site.
        root.mkdir(mode=0o700)
        try:
            for child in stage.iterdir():
                child.rename(root / child.name)
            root.chmod(0o755)
        except BaseException:
            shutil.rmtree(root)
            raise
    print('Installed compiled candidate ' + version + ' at ' + str(root))
    print('PHP service account: ' + user.pw_name + '; document root: ' + str(root / 'public'))
    print('Configure HTTPS and database, then visit the browser installer.')
    print('Checksum verification is not official release-signature verification.')

if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('archive', type=Path)
    parser.add_argument('sha256', help='Trusted SHA-256 for the inner installation ZIP')
    parser.add_argument('--root', type=Path, default=ROOT, help='New application directory under root-controlled ancestors')
    parser.add_argument('--service-user', default='www-data', help='Existing unprivileged PHP/worker account')
    args = parser.parse_args()
    try:
        install(args.archive, args.sha256, args.root, args.service_user)
    except (OSError, ValueError, zipfile.BadZipFile, RuntimeError) as exc:
        parser.exit(1, 'Installation rejected: ' + str(exc) + '\n')
