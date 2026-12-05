#!/usr/bin/env bash
# Shared CI-only assertions; never print recovery hashes or plaintext codes.
owner_recovery_state() {
    psql -X -h 127.0.0.1 -U polyversal -d "$1" -v ON_ERROR_STOP=1 -Atc \
        "select mfa_recovery_hashes::jsonb from users where username='browserowner' and role='owner'" | python3 -c '
import json, re, sys
try:
    hashes = json.load(sys.stdin)
    if not isinstance(hashes, list) or any(not isinstance(h, str) or not re.fullmatch(r"[a-f0-9]{64}", h) for h in hashes) or len(set(hashes)) != len(hashes):
        raise ValueError()
    print(json.dumps(hashes, separators=(",", ":")))
except (ValueError, TypeError):
    sys.exit("Invalid or missing owner recovery-code state")
'
}

expected_after_recovery() {
    python3 - "$1" "$2" <<'PY'
import hashlib, json, re, sys
from pathlib import Path
try:
    hashes = json.loads(sys.argv[1])
    code = Path(sys.argv[2]).read_text().strip().lower()
    if not re.fullmatch(r'[a-f0-9]{24}', code):
        raise ValueError()
    digest = hashlib.sha256(code.encode()).hexdigest()
    if not isinstance(hashes, list) or hashes.count(digest) != 1:
        raise ValueError()
    hashes.remove(digest)
    print(json.dumps(hashes, separators=(',', ':')))
except (OSError, ValueError, TypeError):
    sys.exit('Expected one unused fixture recovery code in the owner state')
PY
}

assert_recovery_state() {
    local actual
    actual=$(owner_recovery_state "$1") || return 1
    if [[ "$actual" != "$2" ]]; then
        printf 'FAIL: %s (unexpected owner recovery-code state)\n' "$3" >&2
        return 1
    fi
    printf 'PASS: %s\n' "$3"
}
