#!/usr/bin/env python3
"""Opt-in root-owned deployment plan. Untrusted application data never supplies shell commands."""
import fcntl
import json
import os
import re
import stat
import subprocess
import sys
from pathlib import Path

def trusted(path, private=False):
    p = Path(path)
    if not p.is_absolute() or p.resolve() != p:
        raise RuntimeError("Non-canonical trusted path")
    for item in [p, *p.parents]:
        s = item.stat()
        if s.st_uid != 0 or s.st_mode & 0o022:
            raise RuntimeError("Untrusted root-owned path")
    if private and p.stat().st_mode & 0o077:
        raise RuntimeError("Plan must be mode 0600")
    return p

def require(pattern, value):
    if not isinstance(value, str) or not re.fullmatch(pattern, value):
        raise RuntimeError("Invalid deployment plan field")
    return value

def main():
    if os.geteuid() != 0 or len(sys.argv) != 2:
        raise RuntimeError("Root operator and plan path required")
    plan = trusted(sys.argv[1], True)
    with plan.open() as handle:
        p = json.load(handle)
    root = trusted(require(r"(?:/var/www/[a-zA-Z0-9_-]+|/srv/polyversal/[a-zA-Z0-9_-]+)", p["root"]))
    version = require(r"\d+\.\d+\.\d+", p["version"])
    digest = require(r"[a-f0-9]{64}", p["sha256"])
    db = require(r"[a-z][a-z0-9_]{0,62}", p["empty_database"])
    user = require(r"[a-z_][a-z0-9_-]*",p["service_user"])
    group = require(r"[a-z_][a-z0-9_-]*",p["service_group"])
    if user == "root" or group == "root":
        raise RuntimeError("Privileged PHP account forbidden")
    fpm = require(r"[a-zA-Z0-9_.@-]+\.service",p["fpm_service"])
    worker = p.get("worker_service")
    if worker is not None:
        worker = require(r"[a-zA-Z0-9_.@-]+\.service",worker)
    if fpm=="php8.3-fpm.service" and p.get("single_site") is not True:
        raise RuntimeError("Shared PHP-FPM requires an isolated site service")
    if str(root).startswith("/srv/polyversal/") and fpm != "polyversal-music-fpm.service":
        raise RuntimeError("The /srv deployment requires the isolated Polyversal PHP-FPM service")
    if p.get("scheduler_disabled") is not True:
        raise RuntimeError("Scheduler must be disabled for this foundation upgrader")
    key=trusted(p["trusted_public_key"])
    script=trusted(root/"bin/activate-upgrade.sh")
    trusted(root/"artisan")
    backup=Path(p["backup_directory"])
    if not backup.is_absolute() or backup.resolve()!=backup or root==backup or root in backup.parents or not backup.is_dir():
        raise RuntimeError("Invalid private backup path")
    if backup.stat().st_mode & 0o077:
        raise RuntimeError("Backup directory must be private")
    method=p.get("backup_method","gpg")
    if method=="age":
        recipient=require(r"age1[023456789acdefghjklmnpqrstuvwxyz]{58}",p["age_recipient"])
        backup_args=["--age-recipient="+recipient]
        backup_env={}
    elif method=="gpg":
        home=Path(p["gnupg_home"])
        if not home.is_absolute() or home.resolve()!=home or root==home or root in home.parents or not home.is_dir():
            raise RuntimeError("Invalid GPG home")
        recipient=require(r"[a-fA-F0-9]{40,64}",p["gpg_recipient"])
        backup_args=["--recipient="+recipient]
        backup_env={"GNUPGHOME":str(home)}
    else:
        raise RuntimeError("Unsupported backup method")
    lock=open("/run/lock/polyversal-"+root.name+"-managed.lock","a")
    fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
    env=dict(os.environ,**backup_env,POLYVERSAL_SERVICE_USER=user,POLYVERSAL_SERVICE_GROUP=group,POLYVERSAL_FPM_SERVICE=fpm)
    def run(args,capture=False):
        return subprocess.run([str(x) for x in args],cwd=root,env=env,check=True,text=True,stdout=subprocess.PIPE if capture else None).stdout
    def artisan(*args,capture=False):
        return run(["/usr/sbin/runuser","-u",user,"--","/usr/bin/php8.3",root/"artisan",*args],capture)
    def system(action, service):
        run(["/usr/bin/systemctl",action,service])
    current=json.loads(artisan("polyversal:managed-upgrade","status",capture=True))
    # Only a root-approved version/digest pair may be claimed. No pending request is a clean no-op.
    claim=json.loads(artisan("polyversal:managed-upgrade","claim",version,digest,capture=True))
    if claim is None:
        return
    request_id=require(r"[a-f0-9]{32}",claim["id"])
    stage=root/"data/updates"/("verified-"+version+"-"+digest+".zip")
    offline=False
    success=False
    try:
        artisan("down")
        offline=True
        if worker:
            system("stop",worker)
        system("stop",fpm)
        artisan("polyversal:managed-upgrade","drained")
        artisan("polyversal:backup",*backup_args,"--output="+str(backup))
        run(["/usr/bin/bash",script,root,stage,str(stage)+".manifest",str(stage)+".sig",key,db,"--offline-confirmed"])
        status=json.loads(artisan("polyversal:managed-upgrade","status",capture=True))
        if status!={"version":version,"database":db}:
            raise RuntimeError("Unexpected activated installation")
        success=True
        artisan("polyversal:managed-upgrade","finish",request_id,"completed")
        artisan("up")
        system("start",fpm)
        if worker:
            system("start",worker)
        print("PASS: managed update activated after administrator request and encrypted backup.")
    except Exception:
        # Do not silently resume traffic on an uncertain or changed installation.
        try:
            status=json.loads(artisan("polyversal:managed-upgrade","status",capture=True))
            if status==current and not success:
                artisan("polyversal:managed-upgrade","finish",request_id,"failed")
                if offline:
                    artisan("up")
                    system("start",fpm)
                    if worker:
                        system("start",worker)
                print("Managed update failed; original installation retained.",file=sys.stderr)
            else:
                print("Managed update requires operator review; no automatic database rollback after activation.",file=sys.stderr)
        except Exception:
            print("Managed update recovery needs operator review.",file=sys.stderr)
        raise

if __name__=="__main__":
    try:
        main()
    except Exception:
        print("Managed upgrade stopped. Inspect restricted service journal and retained installation.",file=sys.stderr)
        sys.exit(1)
