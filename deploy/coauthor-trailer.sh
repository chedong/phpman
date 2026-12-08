#!/bin/sh
# Print the Co-Authored-By trailer for an automated release commit (#295).
#
# The repo's convention (AGENTS.md / CLAUDE.md) is:
#
#   Co-Authored-By: Claude code <version> with <model> <noreply@domain>
#
# with all three values read from the *current session*, not hard-coded. A
# `make release` commit is created by the shell, so the Makefile asks this
# script. It prints nothing unless all three parts are discoverable — a made-up
# trailer is worse than none, and an empty line simply means the release commit
# has no co-author line.
#
# Overrides (used by the test): CLAUDE_BIN, CLAUDE_TRANSCRIPT,
# ANTHROPIC_BASE_URL, HOME.
set -u

BIN=${CLAUDE_BIN:-claude}
command -v "$BIN" >/dev/null 2>&1 || exit 0

VERSION=$("$BIN" --version 2>/dev/null | grep -oE '[0-9]+\.[0-9]+\.[0-9]+' | head -1)
[ -n "$VERSION" ] || exit 0

HOST=''
case "${ANTHROPIC_BASE_URL:-}" in
    http*://*)
        HOST=$(printf '%s' "$ANTHROPIC_BASE_URL" | sed -E 's#^[A-Za-z]+://([^/]+).*#\1#')
        ;;
esac
[ -n "$HOST" ] || exit 0

TRANSCRIPT=${CLAUDE_TRANSCRIPT:-}
if [ -z "$TRANSCRIPT" ] && [ -n "${CLAUDE_CODE_SESSION_ID:-}" ]; then
    TRANSCRIPT=$(ls -1t "$HOME"/.claude/projects/*/"$CLAUDE_CODE_SESSION_ID".jsonl 2>/dev/null | head -1)
fi
[ -n "$TRANSCRIPT" ] && [ -r "$TRANSCRIPT" ] || exit 0

MODEL=$(grep -o '"model":"[^"]*"' "$TRANSCRIPT" 2>/dev/null \
    | sed -e 's/^"model":"//' -e 's/"$//' \
    | sort -u | head -1)
[ -n "$MODEL" ] || exit 0

printf 'Co-Authored-By: Claude code %s with %s <noreply@%s>\n' "$VERSION" "$MODEL" "$HOST"
