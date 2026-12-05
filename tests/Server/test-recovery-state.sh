#!/usr/bin/env bash
# Local preflight for shared assertions; no database or real credentials.
set -euo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/recovery-state.sh"
psql() { printf '%s\n' "$MOCK_STATE"; }
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
printf '%s' 'abcdefabcdefabcdefabcdef' > "$work/code"
digest=$(sha256sum "$work/code" | cut -d' ' -f1)
for n in 8 7 6 1; do
    MOCK_STATE=$(python3 - "$digest" "$n" <<'PY'
import hashlib, json, sys
print(json.dumps([sys.argv[1]] + [hashlib.sha256(str(i).encode()).hexdigest() for i in range(int(sys.argv[2])-1)]))
PY
)
    before=$(owner_recovery_state fake)
    after=$(expected_after_recovery "$before" "$work/code")
    python3 - "$before" "$after" "$digest" <<'PY'
import json, sys
b, a, h = json.loads(sys.argv[1]), json.loads(sys.argv[2]), sys.argv[3]
assert a == [x for x in b if x != h] and len(a) == len(b)-1
PY
    assert_recovery_state fake "$before" "preserved state with $n codes"
    if assert_recovery_state fake "$after" 'incorrect consumption' >/dev/null 2>&1; then exit 1; fi
    MOCK_STATE=$after
    assert_recovery_state fake "$after" "one code consumed from $n"
    if expected_after_recovery "$after" "$work/code" >/dev/null 2>&1; then exit 1; fi
done
MOCK_STATE='["not-a-hash"]'; if owner_recovery_state fake >/dev/null 2>&1; then exit 1; fi
MOCK_STATE="[\"$digest\",\"$digest\"]"; if owner_recovery_state fake >/dev/null 2>&1; then exit 1; fi
MOCK_STATE=''; if owner_recovery_state fake >/dev/null 2>&1; then exit 1; fi
printf 'invalid' > "$work/code"; if expected_after_recovery "[]" "$work/code" >/dev/null 2>&1; then exit 1; fi
psql() { return 1; }
if owner_recovery_state fake >/dev/null 2>&1; then exit 1; fi
echo 'PASS: recovery-state helper positive and negative cases'
