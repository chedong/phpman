<?php
function h ($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
}

/**
 * Detect if a line (after backspace/ANSI processing) is a section heading,
 * and return its level + text.
 *
 * Handles 4 heading patterns:
 *   Level 1 (##): ALL_CAPS text (perldoc .SH, man .SH bold via **..**)
 *   Level 2 (###): Indented title case (perldoc .SS),
 *                   italic (man .SS via _.._),
 *                   indented bold groups (man .SS bold via **..** **..**)
 *
 * @return array{level:int, text:string}|null
 */
/**
 * Level 2 heading detection strategies.
 * Each returns ['level' => 2, 'text' => ...] or null.
 * Kept as private helpers called only by detectHeadingType().
 */

/**
 * L2: man .SS italic — "_Subheading_" (entire line wrapped in single _)
 * Must check BEFORE L1 because strip '_' from "_Filename_" → "Filename"
 * would otherwise hit the L1 mixed-case regex.
 */

function serverValue (string $key, string $default = ""): string {
    return isset($_SERVER[$key]) ? (string)$_SERVER[$key] : $default;
}

/**
 * The configured public URL of this install: the PHPMAN_BASE_URL constant
 * (set in phpman.config.php), else the env var, else "" for "not configured".
 */
function configuredBaseUrl (): string {
    if (defined('PHPMAN_BASE_URL') && PHPMAN_BASE_URL !== '') return PHPMAN_BASE_URL;
    $env = getenv('PHPMAN_BASE_URL');
    return ($env !== false && $env !== '') ? $env : '';
}

function scriptName (): string {
    // Prefer PHPMAN_BASE_URL over $_SERVER['SCRIPT_NAME'], which returns local
    // filesystem paths in CLI. Falls back to $_SERVER, then default "phpMan.php".
    $path = parse_url(configuredBaseUrl(), PHP_URL_PATH);
    if (is_string($path) && $path !== '') return $path;
    return serverValue("SCRIPT_NAME", "phpMan.php");
}

/**
 * Get a safe host value for canonical URLs and Schema.org output.
 *
 * The install's configured public URL decides the host; the request supplies one
 * only when there is nothing configured to compare against. This is a match, not
 * a format check, and that is the point: "evil.com" is a perfectly well-formed
 * host, so validating HTTP_HOST never kept it out of <link rel=canonical> or
 * JSON-LD — only ignoring it does.
 */
function getSafeHost (): string {
    $base = configuredBaseUrl();
    $configured = parse_url($base, PHP_URL_HOST);
    if (is_string($configured) && $configured !== "") {
        $port = parse_url($base, PHP_URL_PORT);
        return is_int($port) ? $configured . ":" . $port : $configured;
    }

    $host = serverValue("HTTP_HOST", "");
    $serverName = serverValue("SERVER_NAME", "");
    // Valid host: alphanumeric, hyphens, dots, optional port (e.g., "example.com:8080")
    if ($host !== "" && preg_match('/^[a-zA-Z0-9]([a-zA-Z0-9\-\.]*[a-zA-Z0-9])?(\:\d+)?$/', $host) === 1) {
        // SERVER_NAME comes from the vhost configuration; HTTP_HOST comes from
        // the request. When the vhost names itself, a Host header that disagrees
        // with it is a forgery, not a route — honouring it would let the caller
        // choose the canonical URL and the Schema.org @id (#272).
        //
        // Only the host part is compared, so a legitimate ":8080" is not read as
        // a mismatch. When SERVER_NAME is empty (some CGI setups) the Host is
        // still used: it is format-checked, and there is nothing to compare
        // against.
        $hostOnly = strtolower((string)preg_replace('/:\d+$/', '', $host));
        if ($serverName === "" || $hostOnly === strtolower($serverName)) {
            return $host;
        }
    }
    return $serverName !== "" ? $serverName : "localhost";
}

/**
 * Get the complete base URL of the current script (e.g. https://www.example.com/phpMan.php).
 *
 * The scheme follows the same rule as the host in getSafeHost(): the configured
 * public URL wins, and the request is consulted only when nothing is configured.
 * Inferring it from the request alone broke behind a TLS-terminating proxy that
 * omits X-Forwarded-Proto — PHPMAN_BASE_URL said https, the request looked like
 * plain http, and <link rel=canonical> plus the Schema.org url went out as
 * http://. (The scheme cannot live in getSafeHost(): that returns host[:port]
 * and its callers pair it with a scheme they compute themselves.)
 */
function baseUrl(): string {
    $proto = parse_url(configuredBaseUrl(), PHP_URL_SCHEME);
    if (!is_string($proto) || $proto === "") {
        $proto = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https" : "http";
        // Check X-Forwarded-Proto for TLS-terminating reverse proxies (Nginx, Cloudflare, AWS ELB)
        if ($proto === "http" && !empty($_SERVER['HTTP_X_FORWARDED_PROTO'])) {
            $proto = $_SERVER['HTTP_X_FORWARDED_PROTO'] === "https" ? "https" : "http";
        }
    }
    return $proto . "://" . getSafeHost() . scriptName();
}

/**
 * Check if the current request is from localhost (like phpinfo() visibility).
 * Used to restrict server version disclosure to local access only.
 */
/**
 * Is this address loopback? Split out from isLocalRequest() so the decision is
 * testable: isLocalRequest() short-circuits on PHP_SAPI === 'cli', and every
 * unit test runs under the CLI SAPI, so the address rule would otherwise never
 * be exercised (#277).
 *
 * An EMPTY address is not loopback. It means the SAPI or a proxy chain did not
 * fill REMOTE_ADDR in, and answering "yes, localhost" there would grant every
 * such request the local-only privileges (server version disclosure, the HSTS
 * skip, and anything added later). Fail closed.
 *
 * Private network IPs (RFC1918) are not loopback either — admin actions use CLI
 * or explicit auth, not IP-based trust.
 */
function isLoopbackAddress (string $addr): bool {
    return in_array($addr, ["127.0.0.1", "::1"], true);
}

function isLocalRequest (): bool {
    // CLI is not a request at all: `php phpMan.php` writes a page to stdout and
    // there is nobody to disclose anything to.
    if (PHP_SAPI === 'cli') return true;

    return isLoopbackAddress(serverValue("REMOTE_ADDR", ""));
}

function requestValue (array $source, string $key): string {
    if (!isset($source[$key]) || is_array($source[$key])) {
        return "";
    }

    return trim((string)$source[$key]);
}

/**
 * Get a GET parameter with amp; fallback for double-encoded &amp; workaround.
 * Some server configurations double-encode & to &amp; in query strings,
 * causing parameter names to be prefixed with "amp;".
 */
function getQueryParam (string $key): string {
    $value = requestValue($_GET, $key);
    if ($value !== "") {
        return $value;
    }
    return requestValue($_GET, "amp;" . $key);
}

function normalizeMode ($mode): string {
    $mode = strtolower(trim((string)$mode));
    $allowed_modes = array(
        "man" => true,
        "perldoc" => true,
        "info" => true,
        "search" => true,
        "copyright" => true,
        "mcp" => true,
        "pydoc" => true,
        "ri" => true,
    );

    return isset($allowed_modes[$mode]) ? $mode : "man";
}

function normalizeParameter ($parameter): string {
    $parameter = trim((string)$parameter);
    // Invalid UTF-8 (a URL like /man/%FF decodes to the single byte 0xFF) makes
    // every /u regex downstream return null instead of failing loudly, and that
    // null then arrives at a `string` parameter — a 500 with an empty body
    // (phpman#268). Reject it here, where the input is still just a string and
    // there is nothing to break. mbstring is a hard install dependency, checked
    // by install.sh's check_mbstring(), so mb_check_encoding() is safe to call.
    //
    // Returning '' sends the request down the "empty parameter" paths every mode
    // already handles (index page, or an empty search), which is the honest
    // answer: there is no page whose name is a byte that is not text.
    if ($parameter !== '' && !mb_check_encoding($parameter, 'UTF-8')) {
        return '';
    }
    $parameter = str_replace(array("/", "\0"), array(" ", ""), $parameter);
    $parameter = preg_replace('/[\x00-\x1F\x7F]+/', ' ', $parameter);
    // Defense-in-depth: reject unambiguous shell metacharacters.
    // All downstream exec() calls use escapeshellarg(), but this guard catches
    // any future call site that might forget. Allows (){}[] for man references
    // like 'ls(1)', perl modules 'Foo::Bar', Ruby classes 'Array#map'.
    if (preg_match('/[;&|`$!<>\n\r\\\\]/', $parameter)) {
        return '';
    }
    // Reject option-shaped names. escapeshellarg() quotes the argument, so it
    // reaches the child as one argv element — but man-db, info and GNU tools
    // still parse a leading '-' as their own option when the slot is not
    // preceded by '--' (getManPage()/getInfoPage() do not use '--', because
    // BSD man's handling of it is unreliable). Measured on production
    // (v4.12.29): /info/--output=<name> made info write a file into the
    // webroot; a page parameter is never a flag, so refusing loses nothing.
    // The MCP route adds the same rejection in normalizeMcpArg() — this now
    // covers the web route and any future caller.
    if ($parameter !== '' && $parameter[0] === '-') {
        return '';
    }
    return trim((string)$parameter);
}

/**
 * Classify a search query. Returns ['query' => ..., 'error' => ...]; error is
 * '' for a valid query and the query is '' when it is invalid or missing.
 *
 * A search query is not a page name: values like "2>&1", "R&D" and "and/or"
 * are legitimate apropos text. getSearchPage() passes the query through
 * escapeshellarg() to apropos and binds it to FTS5, so shell metacharacters
 * are inert there. The two things that must not reach a binary are a leading
 * '-' (apropos would parse it as an option) and control characters. '/' is
 * kept: "and/or" is a real query and apropos receives it as one escaped argv
 * element. Invalid UTF-8 is rejected as before (#268) because the /u regexes
 * downstream would return null.
 *
 * normalizeSearchQuery() is the web route's view (invalid → ''); the MCP route
 * reads 'error' so it can distinguish "invalid" from "missing" (#297).
 *
 * @return array{query: string, error: string}
 */
function parseSearchQuery (string $query): array {
    $query = trim($query);
    if ($query === '') {
        return ['query' => '', 'error' => ''];
    }
    if (!mb_check_encoding($query, 'UTF-8')) {
        return ['query' => '', 'error' => 'invalid UTF-8'];
    }
    if (preg_match('/[\x00-\x1F\x7F]/', $query)) {
        return ['query' => '', 'error' => 'control characters are not allowed'];
    }
    if ($query[0] === '-') {
        return ['query' => '', 'error' => "must not start with '-'"];
    }
    return ['query' => $query, 'error' => ''];
}

/**
 * Search-query normalizer for the web route: same rule as the MCP cli_search
 * path, but invalid queries become '' (an empty search) instead of an error.
 */
function normalizeSearchQuery (string $query): string {
    $parsed = parseSearchQuery($query);
    return $parsed['error'] === '' ? $parsed['query'] : '';
}

function normalizeSection ($section): string {
    $section = trim((string)$section);
    if (preg_match("/^[A-Za-z0-9_]+$/", $section) !== 1) {
        return "";
    }

    return $section;
}

/**
 * Validate raw PATH_INFO before segment parsing. Rejects URL attacks and
 * scanner probes (e.g. /man/DUPLICITY/sftp:/onedrive:/gdocs:/...).
 *
 * Catches four malformed shapes:
 *   - tooLong:  total path length > 100 chars (no valid phpMan URL is this long)
 *   - tooDeep:  more than 5 path segments
 *   - hasProto: ':/' pattern (URI scheme prefix like sftp://, http://)
 *   - hasProtocolColon: any segment contains a ':' that is NOT part of a '::'
 *                       pair (Perl package separator). Single colons indicate
 *                       protocol-prefix crawlers like sftp:, onedrive:, gdocs:.
 *                       Valid Perl modules (Dpkg::Control::HashCore, std::string)
 *                       always have colons in '::' pairs and pass through.
 *
 * Returns the failing condition name, or empty string if PATH_INFO is valid.
 */
function validatePathInfo (string $pathInfo): string {
    if ($pathInfo === "") {
        return "";
    }
    $rawSegments = explode('/', trim($pathInfo, '/'));
    if (strlen($pathInfo) > 100) {
        return "tooLong";
    }
    if (count($rawSegments) > 5) {
        return "tooDeep";
    }
    if (preg_match('#:/#', $pathInfo) === 1) {
        return "hasProto";
    }
    foreach ($rawSegments as $seg) {
        // Count ':' not adjacent to another ':' (i.e. NOT part of Perl '::').
        // Dpkg::Control::HashCore -> 0 single colons (all 4 colons are paired).
        // sftp:onedrive:gdocs:   -> 3 single colons (none are paired).
        $decoded = rawurldecode($seg);
        $singleColons = preg_match_all('/(?<!:):(?!:)/', $decoded);
        if ($singleColons > 0) {
            return "hasProtocolColon";
        }
    }
    return "";
}

/**
 * #45: detect a malformed segment in a format-eligible position and return the
 * canonical path to redirect to, or null when the URL needs no redirect.
 *
 * A format-eligible segment is malformed when it is neither a known output
 * format nor a valid section name. normalizeSection() erases such a segment to
 * "", which makes the request indistinguishable from "no section given" — so
 * phpMan served the default section as a full HTML page (200) instead of
 * reporting the bad URL. The trigger in the wild is phpMan's own markdown
 * output: clients extracting URLs with a naive /https?:\S+/ regex keep the
 * closing ")" of "[ls](.../man/ls/1/markdown)".
 *
 * The canonical path drops every malformed segment; when the last segment was
 * one of them and begins with a currently-valid format token, that token is
 * kept as the format. Retired format tokens (e.g. "mcp") are deliberately NOT
 * recovered — their canonical URL no longer resolves, so recovering one would
 * only add a redirect hop.
 *
 * @param array $segments non-empty PATH_INFO segments, in URL order
 * @param int   $start    first format-eligible index: 2 when $segments[0] is a
 *                        mode, 1 when the mode was omitted
 * @param string $mode    the mode as it appears in the path, "" when omitted.
 *                        Decides whether a section is a real lookup parameter.
 */
function malformedSegmentRedirect (array $segments, int $start, string $mode = ""): ?string {
    // Modes where a section actually selects content. Everywhere else it is
    // display-only (perldoc/info/pydoc/ri pass it to the renderer and ignore it
    // for the lookup), and the site never emits such a URL itself: the footer
    // format links, the sitemap and the JSON canonical only append a section for
    // man mode. Accepting one minted a 200 for every /{mode}/{name}/{anything} —
    // /perldoc/File::Find/notaformat rendered "perldoc(notaformat)" for the same
    // page — so an unbounded URL space of duplicates. A path segment cannot even
    // express perldoc's real section values (-f / -q contain '-', which
    // normalizeSection() rejects, and those are already handled below).
    $sectionIsLookup = $mode === "" || in_array(strtolower($mode), ["man", "search"], true);

    $count = count($segments);
    $malformed = [];
    for ($i = $start; $i < $count; $i++) {
        if (in_array(strtolower($segments[$i]), PHPMAN_OUTPUT_FORMATS)) {
            continue;
        }
        if (normalizeSection($segments[$i]) === "") {
            $malformed[] = $i;
        } elseif (!$sectionIsLookup && $i === $start) {
            // Section position on a mode that has no use for a section.
            $malformed[] = $i;
        }
    }
    if ($malformed === []) {
        return null;
    }

    $kept = [];
    foreach ($segments as $i => $seg) {
        if (!in_array($i, $malformed, true)) {
            $kept[] = $seg;
        }
    }

    // Recover the format token only when the malformed segment came last: a
    // later segment may already have supplied the format, and appending here
    // would put two format tokens in the path.
    $last = $malformed[count($malformed) - 1];
    if ($last === $count - 1) {
        $lower = strtolower($segments[$last]);
        $best = null;
        foreach (PHPMAN_OUTPUT_FORMATS as $fmt) {
            // Longest match wins, so a future short token ("md") cannot shadow
            // a longer one that shares its prefix ("markdown").
            if (strpos($lower, $fmt) === 0 && ($best === null || strlen($fmt) > strlen($best))) {
                $best = $fmt;
            }
        }
        if ($best !== null) {
            $kept[] = $best;
        }
    }

    // Segments are passed through as they arrived (already URL-encoded); only
    // the format token appended above is ours, and it is a fixed safe token.
    return "/" . implode("/", $kept);
}

/**
 * The "nothing matched" body for a 404 fallback page (#252).
 *
 * An empty fallback used to render as a bare title (markdown, 45 bytes) or as a
 * completely empty body (json, 0 bytes) — both read as "this page is broken"
 * rather than as "nothing matched", and the page is then served from a negative
 * row (24h; since #293 only a cut-off primary lookup gets the 600s row), so it
 * stayed that way.
 *
 * The json/mcp shape deliberately stays a real envelope with an empty `results`
 * array — that is the machine-readable "nothing matched" — and carries the
 * explanation in a sibling `note` rather than replacing the structure with prose.
 *
 * $mode is the mode whose fallback ran ("pydoc", "ri"); $reason says why this
 * mode's search did not match, in the caller's own terms.
 */
/**
 * Is this search parameter a whole-section listing — "(1)", "(2)" … "(9)", "(n)"?
 *
 * These are not keywords. getSearchPage() already routes them to
 * `apropos -s N .`, which returns a whole section in ~0.03s on the server. What
 * made those requests take 21-23s was the pydoc/ri cascade that runs after it:
 * `pydoc3 -k '(1)'` imports the entire stdlib to match nothing (measured 7.97s,
 * 0 results) and `ri '(1)'` likewise (0.39s, 0 results). Neither can ever match
 * a section listing, so the search branch skips both for these.
 *
 * The same pattern appears inside getSearchPage() as $sectionOnly; this function
 * exists so the guard at the call site is named and testable.
 */
function isSectionListingQuery(string $parameter): bool {
    return preg_match('/^\(([0-9n]+)\)$/', trim($parameter)) === 1;
}

function noMatchNotice (string $mode, string $parameter, string $format, string $reason): string {
    if ($format === "json" || $format === "mcp") {
        // JSON_INVALID_UTF8_SUBSTITUTE: $parameter comes straight from the URL
        // and normalizeParameter() does not require valid UTF-8. Without this
        // flag json_encode() returns false for e.g. /pydoc/%FF/json, and the
        // `: string` return type coerces that to '' — a 404 with
        // Content-Type: application/json and ZERO bytes, which is exactly the
        // empty-JSON failure this notice exists to prevent (#252).
        $jsonFlags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;
        $result = json_encode(array(
            "mode"      => $mode,
            "parameter" => $parameter,
            "results"   => array(),
            "note"      => $reason,
        ), $jsonFlags);
        if ($format === "mcp") {
            $result = json_encode(array(
                "content" => array(array("type" => "text", "text" => $result)),
                "structuredContent" => json_decode($result, true)
            ), $jsonFlags | JSON_PRETTY_PRINT);
        }
        return $result;
    }
    if ($format === "markdown") {
        return "> " . $reason . "\n";
    }
    return "<p>" . h($reason) . "</p>\n";
}


// normalizeMode: validate and normalize the display mode parameter
