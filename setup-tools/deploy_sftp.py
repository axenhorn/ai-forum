#!/usr/bin/env python3
"""Manual SFTP deployment for ai-forum, read-only preview and no deletions.

Deploys public/, src/ and scripts/ to the ai-forum folder on One.com.
SFTP_ROOT is the ai-forum folder itself (its parent is NOT deployed);
One.com hosting for ai.axenhorn.app must point its webroot to
<SFTP_ROOT>/public/. config.php lives in SFTP_ROOT, one level above
public/, and is created directly on the server - never deployed.

NOT deployed: schema.sql, README.md, config.php / config.php.example,
.github/, .git/ and the root .htaccess. No files are ever deleted.
"""
import base64
import hashlib
import os
import pathlib
import posixpath
import stat
import re
import sys
import uuid

import paramiko

ROOT = os.environ.get("SFTP_ROOT", "")
DEPLOY_DIRS = [pathlib.Path("public"), pathlib.Path("src"), pathlib.Path("scripts")]
# Verified host key used for the existing One.com deployment workflows.
EXPECTED = "SHA256:iDgAh/1dj9HyXk3nOztS6nK7jJI1IyR2uUrxDCF9kI8"
SKIP_DIRS = {"private", "vendor", "uploads", "node_modules", ".git"}
SKIP_NAMES = {"config.php", "config.php.example", "schema.sql", "README.md",
              "settings.php", "secrets.php", "credentials.json", ".env"}
SKIP_EXT = {".sql", ".log", ".bak", ".backup", ".zip", ".gz", ".sqlite", ".db"}
MODE = os.environ.get("DEPLOY_MODE", "preview")
CONFIRM = os.environ.get("DEPLOY_CONFIRM", "")
BACKUP = os.environ.get("BACKUP_CONFIRMED", "false")

if MODE not in {"preview", "publish"}:
    sys.exit("Invalid deployment mode")
if MODE == "publish" and (CONFIRM != "PUBLICERA AI-FORUM" or BACKUP != "true"):
    sys.exit("Publication requires exact confirmation and backup acknowledgement")
if not ROOT:
    sys.exit("Missing SFTP_ROOT secret: the ai-forum folder on One.com (webroot is <SFTP_ROOT>/public/)")
for source in DEPLOY_DIRS:
    if not source.is_dir():
        sys.exit("Missing local directory: " + str(source))


# A stale layout can pass php -l but crash every authenticated page.
# Check the actual view dependencies before opening the SFTP connection.
views = "\n".join(page.read_text(encoding="utf-8") for page in pathlib.Path("public").glob("*.php"))
layout = pathlib.Path("src/layout.php").read_text(encoding="utf-8")
styles = pathlib.Path("public/assets/style.css").read_text(encoding="utf-8")
for helper in ("ui_icon", "ui_portrait"):
    if re.search(rf"\b{helper}\s*\(", views) and not re.search(rf"\bfunction\s+{helper}\s*\(", layout):
        sys.exit(f"Missing {helper} in src/layout.php. Merge the current dashboard layout before publishing.")
for selector in ("kanban", "roster"):
    if f'class="{selector}"' in views and f".{selector}" not in styles:
        sys.exit(f"Missing .{selector} in style.css. Merge the current dashboard styles before publishing.")


class PinnedHost(paramiko.MissingHostKeyPolicy):
    def missing_host_key(self, client, hostname, key):
        fingerprint = "SHA256:" + base64.b64encode(hashlib.sha256(key.asbytes()).digest()).decode().rstrip("=")
        if key.get_name() != "ssh-ed25519" or fingerprint != EXPECTED:
            raise paramiko.SSHException("SSH server fingerprint mismatch")
        client.get_host_keys().add(hostname, key.get_name(), key)


def digest_remote(sftp, remote):
    digest = hashlib.sha256()
    with sftp.open(remote, "rb") as stream:
        while chunk := stream.read(65536):
            digest.update(chunk)
    return digest.digest()


def check_dir(sftp, directory):
    info = sftp.lstat(directory)
    if not stat.S_ISDIR(info.st_mode):
        raise RuntimeError("Expected real directory: " + directory)


def check_webroot(sftp):
    # One.com may expose the configured folder as a symlink.
    info = sftp.stat(ROOT)
    if not stat.S_ISDIR(info.st_mode):
        raise RuntimeError("Configured ai-forum folder is not a directory")


def ensure_dir(sftp, directory):
    if directory != ROOT and not directory.startswith(ROOT + "/"):
        raise RuntimeError("Directory outside configured ai-forum folder")
    check_webroot(sftp)
    parts = directory[len(ROOT):].strip("/").split("/") if directory != ROOT else []
    current = ROOT
    for part in parts:
        current = posixpath.join(current, part)
        try:
            check_dir(sftp, current)
        except FileNotFoundError:
            sftp.mkdir(current)
            check_dir(sftp, current)


files = []
for source in DEPLOY_DIRS:
    for path in source.rglob("*"):
        if path.is_symlink() or not path.is_file():
            continue
        rel = path.relative_to(pathlib.Path("."))
        if any(part in SKIP_DIRS for part in rel.parts[:-1]):
            continue
        if rel.name in SKIP_NAMES or rel.suffix.lower() in SKIP_EXT:
            continue
        # Root .htaccess is skipped (it is at repo root, not in public/);
        # public/.htaccess is deployed, it forces HTTPS for the site.
        if rel == pathlib.Path(".htaccess"):
            continue
        files.append((rel.as_posix(), path))
if not files or len(files) > 400:
    sys.exit("Unexpected file count; stopping")

client = paramiko.SSHClient()
client.load_system_host_keys()
client.set_missing_host_key_policy(PinnedHost())
try:
    client.connect(hostname=os.environ["SFTP_HOST"], username=os.environ["SFTP_USER"],
                   password=os.environ["SFTP_PASSWORD"], port=22, timeout=12,
                   look_for_keys=False, allow_agent=False)
    sftp = client.open_sftp()
    try:
        check_webroot(sftp)
        actions = []
        # Install sign-in dependencies before any PHP entry point references them.
        def upload_order(item):
            name = item[0]
            if name.startswith('src/php-jwt/') or name == 'src/remember.php':
                return (0, name)
            if name in ('src/bootstrap.php', 'src/google_login.php'):
                return (1, name)
            return (2, name)

        for rel, path in sorted(files, key=upload_order):
            remote = posixpath.join(ROOT, rel)
            current = ROOT
            for part in rel.split("/")[:-1]:
                current = posixpath.join(current, part)
                try:
                    check_dir(sftp, current)
                except FileNotFoundError:
                    break
            try:
                info = sftp.lstat(remote)
                if not stat.S_ISREG(info.st_mode):
                    raise RuntimeError("Refusing non-regular target: " + rel)
                if digest_remote(sftp, remote) != hashlib.sha256(path.read_bytes()).digest():
                    actions.append(("UPDATE", rel, path, remote))
            except FileNotFoundError:
                actions.append(("ADD", rel, path, remote))
        for action, rel, _, _ in actions:
            print(action, rel)
        print("Files compared:", len(files), "Changes:", len(actions))
        if MODE == "preview":
            print("DRY RUN ONLY: no remote changes")
        else:
            # Backups are performed independently, not by this script.
            for action, rel, path, remote in actions:
                ensure_dir(sftp, posixpath.dirname(remote))
                try:
                    info = sftp.lstat(remote)
                    if not stat.S_ISREG(info.st_mode):
                        raise RuntimeError("Unsafe target changed: " + rel)
                except FileNotFoundError:
                    if action != "ADD":
                        raise RuntimeError("Target disappeared: " + rel)
                temp = remote + ".deploy-" + uuid.uuid4().hex + ".tmp"
                try:
                    with sftp.open(temp, "wb") as out, path.open("rb") as inp:
                        while chunk := inp.read(65536):
                            out.write(chunk)
                    if digest_remote(sftp, temp) != hashlib.sha256(path.read_bytes()).digest():
                        raise RuntimeError("Upload checksum mismatch: " + rel)
                    sftp.posix_rename(temp, remote)
                    print("PUBLISHED", rel)
                finally:
                    try:
                        sftp.remove(temp)
                    except IOError:
                        pass
            print("Publication complete; no remote files deleted")
    finally:
        sftp.close()
finally:
    client.close()
