#!/usr/bin/env bash
# Builds docs/testing/tester-scripts.md (the single file pasted into the team's
# Google Doc) from the parts in docs/testing/tester-scripts/.
# Edit the parts, never the combined file. Run: docs/testing/build-tester-scripts.sh
# Each part carries its own "As of YYYY-MM-DD HH:MM EST/EDT." line; update it
# whenever you change that part.
set -euo pipefail
cd "$(dirname "$0")"

out=tester-scripts.md
tmp=$(mktemp)
first=1
for part in tester-scripts/*.md; do
    [ "$first" = 1 ] || printf '\n' >> "$tmp"
    first=0
    cat "$part" >> "$tmp"
    [ -z "$(tail -c1 "$part")" ] || printf '\n' >> "$tmp"
done
cat -s "$tmp" > "$out"; rm "$tmp"
chmod 644 "$out"
echo "Wrote docs/testing/$out ($(wc -l < "$out") lines)"
