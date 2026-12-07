#!/bin/bash
# A password in a command's argv is readable by every local user in /proc/<pid>/cmdline
# (/proc is mounted without hidepid). Credentials go in the environment (REDISCLI_AUTH),
# on stdin, or as an ACL hash ('#<sha256>'). This fails on any shell script outside
# tests/ that hands a ValKey password to a command line.
#   bash tests/no-secret-in-argv.sh [repo root]
set -uo pipefail
ROOT="${1:-$(cd "$(dirname "$0")/.." && pwd)}"
cd "$ROOT" || exit 2
fail=0
check() {  # <description> <extended regex>
    local hits
    hits=$(git ls-files -z -- '*.sh' 'install.sh' 'scripts/*' 'lib/*' 2>/dev/null \
        | grep -zv -E '^(tests?|ARCHIVE)/|/tests?/' \
        | xargs -0 -r grep -n -E "$2" 2>/dev/null \
        | grep -v -E '^[^:]+:[0-9]+:[[:space:]]*#')
    if [[ -n "$hits" ]]; then
        echo "FAIL $1:"; printf '  %s\n' "${hits//$'\n'/$'\n'  }"; fail=1
    else
        echo "ok   $1"
    fi
}
check "a password given to a command with -a or --pass" \
      '(valkey|redis)-cli[^|;&]*[[:space:]](-a|--pass)[[:space:]]|[[:space:]](-a|--pass)[[:space:]]+"?\$(\(cat|\(<|\{?[A-Za-z_]*([Pp][Aa][Ss][Ss]|PW|_pw|[Ss][Ee][Cc][Rr][Ee][Tt]))'
check "a plaintext password in an ACL SETUSER argument ('>\$pw')" \
      '(resetpass|[[:space:]]on)[[:space:]]+">\$'
check "a password inside a sed expression" \
      'sed[[:space:]].*(requirepass|masterauth)[^"]*\$'
exit $fail
