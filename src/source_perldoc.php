<?php
function getPerldocPage (string $parameter, string $format = "html"): string {
    $lines = array();
    $width = intval(PHPMAN_WIDTH);
    // pod2text -w controls output width at the POD formatter level (replaces MANWIDTH
    // Pipeline: perldoc -l locates source → head -1 picks first file → pod2text formats.
    // head -1 prevents multi-file concatenation when perldoc -l returns multiple paths.
    // Falls back to raw perldoc if pod2text pipeline fails (e.g. source not found).
    $cmd = "perldoc -l ".escapeshellarg($parameter)." 2>/dev/null | head -1 | tr '\\n' '\\0' | xargs -0 pod2text -w " . escapeshellarg((string)$width) . " 2>/dev/null";  // #24: xargs -0 for space-safe paths
    phpManExec($cmd, $lines, $return_code);
    if ($return_code === 0 && count($lines) > 0) {
        if ($format === "markdown") return formatManPerlDocToMarkdown($lines, $parameter, "perldoc");        if ($format === "json" || $format === "mcp") return formatPageOutput($lines, $parameter, "", "perldoc", $format);
        return formatManPerlDoc($lines, "perldoc");
    }

    // Fallback: raw perldoc (for entries pod2text can't process, e.g. virtual docs)
    $lines = array();
    phpManExec("perldoc ".escapeshellarg($parameter), $lines, $return_code);
    if ($return_code === 0) {
        if ($format === "markdown") return formatManPerlDocToMarkdown($lines, $parameter, "perldoc");        if ($format === "json" || $format === "mcp") return formatPageOutput($lines, $parameter, "", "perldoc", $format);
        return formatManPerlDoc($lines, "perldoc");
    }

    // try build in function
    $lines = array();
    phpManExec("perldoc -f ".escapeshellarg($parameter), $lines, $return_code);
    if ($return_code === 0) {
        if ($format === "markdown") return formatManPerlDocToMarkdown($lines, $parameter, "perldoc", "-f");        if ($format === "json" || $format === "mcp") return formatPageOutput($lines, $parameter, "-f", "perldoc", $format);
        return formatManPerlDoc($lines, "perldoc");
    }

    // try perldoc search
    $lines = array();
    phpManExec("perldoc -q ".escapeshellarg($parameter), $lines, $return_code);
    if ($return_code === 0) {
        if ($format === "markdown") return formatManPerlDocToMarkdown($lines, $parameter, "perldoc", "-q");        if ($format === "json" || $format === "mcp") return formatPageOutput($lines, $parameter, "-q", "perldoc", $format);
        return formatManPerlDoc($lines, "perldoc");
    }

    return "";
}

//get specified module's pydoc3 page

function getPerldocIndex (string $format = "html"): string {
    return getSearchPage("perl", "", $format);
}

/**
 * What to show when perldoc found nothing (#300, the perldoc half).
 *
 * Same reasoning as pydocNoMatchNotice(): an empty body reads as "broken"
 * rather than "not found", and an empty body is exactly what the telemetry
 * recorded as `bytes=0` for every perldoc miss. perldoc searches the installed
 * modules and their POD, so a sub or method name that no installed module
 * documents cannot be found this way.
 */
function perldocNoMatchNotice (string $parameter, string $format): string {
    $reason = 'No Perl documentation matches "' . $parameter . '". perldoc searched the '
            . 'installed modules and their POD; a sub or method name that no installed '
            . 'module documents cannot be found this way.';
    return noMatchNotice("perldoc", $parameter, $format, $reason);
}

//get info page index page
