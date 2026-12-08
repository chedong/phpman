<?php

/**
 * Raised by the MCP tool implementations when the caller's arguments are at
 * fault — an unknown tool name, or a required parameter left out. These are
 * JSON-RPC -32602 "Invalid params" with the message kept intact, not -32603
 * "Internal error": the request was malformed, nothing broke on our side.
 */
class McpInvalidParams extends Exception {}

function getMcpToolDefinitions (): array {
    return [
        [
            "name" => "cli_help",
            "description" => "Get structured man / perldoc / info / pydoc3 / ri page for a command or module. Returns sections with sub-sections, synopsis, and full content. Supports all Unix/Linux commands, Perl modules (e.g. File::Basename), and GNU info pages.",
            "inputSchema" => [
                "type" => "object",
                "properties" => [
                    "command" => [
                        "type" => "string",
                        "description" => "Command or module name (e.g. 'ls', 'git', 'File::Basename', 'bash', 'json', 'Array#map')"
                    ],
                    "section" => [
                        "type" => "string",
                        "description" => "Optional manual section number (e.g. '1' for user commands, '3pm' for Perl modules). Omit for best-match behavior."
                    ]
                ],
                "required" => ["command"]
            ]
        ],
        [
            "name" => "cli_search",
            "description" => "Search Unix/Linux man pages, Perl modules, Python docs, and Ruby docs by keyword. Uses full-text search (FTS5) across all documentation sources. Returns matching command names with sections, one-line descriptions, and detail links. Faster and more comprehensive than apropos.",
            "inputSchema" => [
                "type" => "object",
                "properties" => [
                    "query" => [
                        "type" => "string",
                        "description" => "Search keyword (e.g. 'recursive delete', 'network', 'cron')"
                    ],
                    "section" => [
                        "type" => "string",
                        "description" => "Optional: restrict to a specific manual section (e.g. '1', '8')"
                    ]
                ],
                "required" => ["query"]
            ]
        ]
    ];
}

/**
 * Clean terminal overstrike and ANSI escape sequences from man/perldoc output.
 * Shared by formatToJSON() and formatManPerlDocToMarkdown().
 * Returns array of cleaned lines with placeholder markers for bold/underline.
 *   \x01..\x02 = bold boundary,  \x03..\x04 = underline boundary
 */

function handleWellKnown (): void {
    // Only allow GET requests for well-known discovery
    if (serverValue("REQUEST_METHOD") !== "GET") {
        http_response_code(405);
        header("Content-Type: application/json; charset=UTF-8");
        header("X-Content-Type-Options: nosniff");
        header("Allow: GET");
        echo json_encode(["error" => "Method not allowed. Use GET."], JSON_UNESCAPED_SLASHES);
        return;
    }

    header("Content-Type: application/json; charset=UTF-8");
    header("X-Content-Type-Options: nosniff");
    header("Cache-Control: public, max-age=3600");
    header("Last-Modified: " . gmdate("D, d M Y H:i:s") . " GMT");

    $base = baseUrl();
    $mcpEndpoint = $base . "/mcp";

    $discovery = [
        "name" => "phpMan",
        "version" => PHPMAN_VERSION,
        "description" => "Unix/Linux man page, Perldoc, and Info page web interface with MCP support",
        "url" => $base,
        "mcp" => [
            "endpoint" => $mcpEndpoint,
            "protocolVersion" => "2024-11-05",
            "transport" => "streamable-http",
            "capabilities" => [
                "tools" => ["listChanged" => false]
            ]
        ],
        "tools" => getMcpToolDefinitions(),  // #48: shared definition
        "endpoints" => [
            "man" => $base . "/man/{command}/{section?}/json",
            "perldoc" => $base . "/perldoc/{module}/json",
            "info" => $base . "/info/{page}/json",
            "search" => $base . "/search/{query}/{section?}/json",
            "markdown" => $base . "/{mode}/{command}/{section?}/markdown"
        ]
    ];

    echo json_encode($discovery, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
}

//handle Mcp protocol request
function handleMcp (): void {
    header("Content-Type: application/json; charset=UTF-8");
    header("X-Content-Type-Options: nosniff");
    // MCP uses text/event-stream for SSE transport, but StreamableHTTP uses plain POST
    // Allow both plain and SSE content types
    header("Cache-Control: no-store, no-cache, must-revalidate");
    header("Pragma: no-cache");

    // Only accept POST requests (#42)
    if (serverValue("REQUEST_METHOD") !== "POST") {
        http_response_code(405);
        header("Allow: POST");
        sendMcpError(null, -32600, "Method not allowed. Use POST.");
        return;
    }

    // API key authentication (#97)
    // Fail-closed: an empty MCP_API_KEY denies every request instead of
    // disabling the check. A mis-generated or emptied phpman.config.php must
    // not silently publish the endpoint.
    // hash_equals() keeps the comparison constant-time.
    $apiKey = serverValue("HTTP_X_API_KEY", "");
    if (MCP_API_KEY === '' || !hash_equals(MCP_API_KEY, $apiKey)) {
        http_response_code(401);
        sendMcpError(null, -32001, "Unauthorized: invalid or missing API key");
        return;
    }

    // Limit request body size to 64KB (#31, #42, #269)
    $maxBody = 65536;
    $contentLength = (int)(serverValue("CONTENT_LENGTH", "0"));
    if ($contentLength > $maxBody) {
        sendMcpError(null, -32700, "Payload too large (max 64KB)");
        return;
    }

    // Read JSON-RPC body.
    //
    // The length argument is what actually enforces the cap. CONTENT_LENGTH is
    // a header, and a `Transfer-Encoding: chunked` request carries none at all —
    // `(int)""` is 0, so the check above passes regardless of how big the body
    // is. Asking for $maxBody + 1 bytes bounds the read no matter what the
    // headers claim, and reading one byte past the limit is how we learn it was
    // too big without ever holding more than 64KB + 1.
    //
    // The header check stays as a fast reject before the read; it is not the
    // guarantee.
    $rawBody = file_get_contents("php://input", false, null, 0, $maxBody + 1);
    if ($rawBody === false) {
        sendMcpError(null, -32700, "Parse error: could not read the request body");
        return;
    }
    if (strlen($rawBody) > $maxBody) {
        sendMcpError(null, -32700, "Payload too large (max 64KB)");
        return;
    }
    if (trim($rawBody) === "") {
        sendMcpError(null, -32700, "Parse error: empty body");
        return;
    }

    $request = json_decode($rawBody, true);
    if ($request === null) {
        sendMcpError(null, -32700, "Parse error: invalid JSON");
        return;
    }

    $method = $request["method"] ?? "";
    $id = $request["id"] ?? null;

    // Also accept "notifications/initialized" as no-op
    if ($method === "notifications/initialized") {
        // MCP spec: client sends this after initialize, server can ignore
        http_response_code(202);
        echo json_encode(["jsonrpc" => "2.0"]);
        return;
    }

    if ($method === "") {
        sendMcpError($id, -32600, "Invalid Request: missing method");
        return;
    }

    switch ($method) {
        case "initialize":
            handleMcpInitialize($id);
            break;
        case "tools/list":
            handleMcpToolsList($id);
            break;
        case "tools/call":
            $params = $request["params"] ?? [];
            if (!is_array($params)) {
                sendMcpError($id, -32602, "Invalid params: params must be an object");
                break;
            }
            handleMcpToolsCall($id, $params);
            break;
        default:
            sendMcpError($id, -32601, "Method not found");
    }
}

function sendMcpError ($id, int $code, string $message): void {
    echo json_encode([
        "jsonrpc" => "2.0",
        "id" => $id,
        "error" => ["code" => $code, "message" => $message]
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}

function sendMcpResult ($id, array $result): void {
    echo json_encode([
        "jsonrpc" => "2.0",
        "id" => $id,
        "result" => $result
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}

function handleMcpInitialize ($id): void {
    $base = baseUrl();
    sendMcpResult($id, [
        "protocolVersion" => "2024-11-05",
        "serverInfo" => [
            "name" => "phpMan",
            "version" => PHPMAN_VERSION
        ],
        "capabilities" => [
            "tools" => ["listChanged" => false]
        ],
        "instructions" => "phpMan provides structured access to Unix/Linux man pages, Perl perldoc modules, and GNU info pages. "
            . "Use cli_help to retrieve the full manual for a command or module (e.g. command='ls', command='git', or command='File::Basename' for Perl; "
            . "optionally pass section='3pm' for Perl modules or another manual section). "
            . "Use cli_search to find commands by keyword across all documentation sources (man, perldoc, info, pydoc3, ri) via full-text FTS5 search. "
            . "Supports partial matches, prefix queries, and Perl module names with :: separators (e.g. query='Apache::Session'). "
            . "More comprehensive than apropos — includes Python, Ruby, and GNU info results in one query. "
            . "Responses include a section outline, synopsis, flag/option table, examples, and see-also references — prefer the section outline to locate "
            . "specific content before reading full sections. "
            . "Web endpoint: {$base}/mcp"
    ]);
}

function handleMcpToolsList ($id): void {
    sendMcpResult($id, [
        "tools" => getMcpToolDefinitions()  // #48: shared definition
    ]);
}

function handleMcpToolsCall ($id, array $params): void {
    $name = $params["name"] ?? "";
    $args = $params["arguments"] ?? [];

    if ($name === "") {
        sendMcpError($id, -32602, "Invalid params: missing tool name");
        return;
    }
    if (!is_array($args)) {
        sendMcpError($id, -32602, "Invalid params: arguments must be an object");
        return;
    }

    try {
        $content = executeMcpTool($name, $args);
        // Content is already MCP-wrapped (format="mcp" produces {"content":[...]})
        // Send as raw result — the wrapper IS the result
        $result = json_decode($content, true);
        if ($result === null) {
            sendMcpError($id, -32603, "Internal error: invalid MCP output");
            return;
        }
        sendMcpResult($id, $result);
    } catch (McpInvalidParams $e) {
        // The caller's fault — name the offending argument instead of hiding
        // it behind a generic "Internal error".
        sendMcpError($id, -32602, "Invalid params: " . $e->getMessage());
    } catch (Throwable $e) {
        phpManLog("MCP internal error: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine());
        sendMcpError($id, -32603, "Internal error");
    }
}

function executeMcpTool (string $name, array $args): string {
    switch ($name) {
        case "cli_help":
            return executeCliHelp($args);
        case "cli_search":
            return executeCliSearch($args);
        default:
            throw new McpInvalidParams("Unknown tool: {$name}");
    }
}

/**
 * Normalize + validate an MCP tool string argument the same way the web route
 * does (phpMan.php normalizeParameter/normalizeSection), plus one extra rule
 * the command path needs: reject values that BEGIN with "-".
 *
 * escapeshellarg() stops shell metacharacters but NOT option injection: a
 * quoted argv element still starts with "-" and man-db parses it as an option.
 * In getManPage() the section slot sits BEFORE the page operand, so an
 * option-shaped section is parsed by man itself — e.g. section "-Hsh -c '…'"
 * would become man's -H (html pager), which man runs via /bin/sh -c after
 * rendering → arbitrary command execution as the web user. normalizeSection()
 * already neutralizes option-shaped sections (it returns "" for anything
 * outside [A-Za-z0-9_]+), so the explicit rejection below only ever fires for
 * command — search queries use validateMcpSearchQuery(), which permits shell
 * metacharacters (they are inert behind escapeshellarg()) and rejects only a
 * leading '-' and control characters.
 */
function normalizeMcpArg (string $value, string $kind, bool $isSection = false): string {
    if ($kind === "section") {
        $value = normalizeSection($value);
    } else {
        $value = normalizeParameter($value);
    }
    if ($value !== "" && $value[0] === "-") {
        throw new McpInvalidParams("Invalid {$kind}: must not start with '-'");
    }
    return $value;
}

function executeCliHelp (array $args): string {
    $command = normalizeMcpArg(trim((string)($args["command"] ?? "")), "command");
    $section = normalizeMcpArg(trim((string)($args["section"] ?? "")), "section", true);

    if ($command === "") {
        throw new McpInvalidParams("Missing required parameter: command");
    }

    // Auto-detect documentation source
    $is_perl = (strpos($command, "::") !== false || $section === "3pm" || $section === "3perl");
    // Ruby instance methods use # (e.g. Array#map)
    $is_ruby = (strpos($command, "#") !== false);
    // Python qualified names use dotted notation without :: (e.g. os.path, json.loads)
    $is_python = (!$is_perl && !$is_ruby && strpos($command, ".") !== false);
    
    if ($is_perl) {
        return getPerldocPage($command, "mcp");
    }
    if ($is_ruby) {
        $content = getRiPage($command, "mcp");
        if ($content !== "") return $content;
    }
    if ($is_python) {
        $content = getPydocPage($command, "mcp");
        if ($content !== "") return $content;
    }
    
    // Try man first (default)
    $content = getManPage($command, $section, "mcp");
    if ($content !== "") return $content;
    
    // Fallback cascade: try pydoc, then ri
    $content = getPydocPage($command, "mcp");
    if ($content !== "") return $content;
    
    $content = getRiPage($command, "mcp");
    if ($content !== "") return $content;

    // Nothing matched anywhere. The call itself succeeded — the command simply
    // has no man/perldoc/info/pydoc/ri page here — so answer with an empty
    // envelope. Returning "" reached handleMcpToolsCall() as unparseable output
    // and was reported as an internal error, which told the agent nothing about
    // whether the command or the server was at fault.
    $empty = [];
    return formatMcpEnvelope(buildJsonData($empty, $command, $section, "man"));
}

/**
 * Validate the cli_search query. A query is not a page name: "2>&1", "R&D" and
 * "and/or" are legitimate apropos text and are already inert behind
 * escapeshellarg(). Only a leading '-' (option injection) and control
 * characters are refused. "Missing" and "invalid" are separate errors: a
 * caller that sent a query should not be told it is absent and retry (#297).
 */
function validateMcpSearchQuery (array $args): string {
    $raw = trim((string)($args["query"] ?? ""));
    if ($raw === "") {
        throw new McpInvalidParams("Missing required parameter: query");
    }
    $parsed = parseSearchQuery($raw);
    if ($parsed["error"] !== "") {
        throw new McpInvalidParams("Invalid query: " . $parsed["error"]);
    }
    return $parsed["query"];
}

function executeCliSearch (array $args): string {
    $query = validateMcpSearchQuery($args);
    $section = normalizeMcpArg(trim((string)($args["section"] ?? "")), "section", true);

    // getSearchPage returns plain JSON for "mcp" format — wrap ONCE here
    $jsonStr = getSearchPage($query, $section, "mcp");
    return formatForOutput($jsonStr, "mcp");
}

//get specified command's man page and convert to html format
