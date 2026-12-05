<?php
/**
 * Remote HTTP git update + DB repair (MELD-258), parallel to backupToken (MELD-131).
 */

/** Minimum length for HTTP remote update token (opt-in). */
define('UPDATE_HTTP_TOKEN_MIN_LEN', 32);

/**
 * Configured HTTP update token, or empty if unset.
 */
function updateHttpTokenConfiguredValue() {
    if(!isset($GLOBALS['updateToken'])) {
        return '';
    }
    return trim((string)$GLOBALS['updateToken']);
}

/**
 * Whether a usable HTTP update token is configured.
 */
function updateHttpTokenConfigured() {
    return strlen(updateHttpTokenConfiguredValue()) >= UPDATE_HTTP_TOKEN_MIN_LEN;
}

/**
 * Token from query id=… or Authorization: Bearer ….
 */
function updateHttpExtractProvidedToken() {
    if(isset($_GET['id']) && (string)$_GET['id'] !== '') {
        return (string)$_GET['id'];
    }
    $header = '';
    if(!empty($_SERVER['HTTP_AUTHORIZATION'])) {
        $header = (string)$_SERVER['HTTP_AUTHORIZATION'];
    }
    elseif(!empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
        $header = (string)$_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
    }
    if(preg_match('/^Bearer\s+(\S+)/i', $header, $m)) {
        return $m[1];
    }
    return '';
}

/**
 * Validate a provided HTTP update token (timing-safe). Never accepts $cronID or $backupToken.
 */
function updateHttpTokenValid($provided) {
    $provided = (string)$provided;
    if($provided === '' || !updateHttpTokenConfigured()) {
        return false;
    }
    $expected = updateHttpTokenConfiguredValue();
    if(strlen($provided) !== strlen($expected)) {
        return false;
    }
    return hash_equals($expected, $provided);
}

/**
 * Pull origin/{branch} and repair DB when code changed or schema is behind.
 *
 * @param string|null $branch
 * @param array{captureReport?:bool} $opts set captureReport to keep integrity HTML
 * @return array{
 *   branch:string,
 *   vCurrent:string,
 *   vNew:string,
 *   updated:bool,
 *   dbRepaired:bool,
 *   needRepair:bool,
 *   lines:string[],
 *   reportHtml:string,
 *   error:?string
 * }
 */
function meldeGitUpdateAndRepair($branch = null, $opts = array()) {
    require_once __DIR__.'/git.php';
    if($branch === null || $branch === '') {
        $branch = getBranchName();
    }
    $captureReport = !empty($opts['captureReport']);
    $pull = gitPullOrigin($branch);
    $result = array(
        'branch' => $pull['branch'],
        'vCurrent' => $pull['vCurrent'],
        'vNew' => $pull['vNew'],
        'updated' => !empty($pull['updated']),
        'dbRepaired' => false,
        'needRepair' => false,
        'lines' => isset($pull['lines']) && is_array($pull['lines']) ? $pull['lines'] : array(),
        'reportHtml' => '',
        'error' => null,
    );

    if($result['updated']) {
        $logentry = new Log;
        $logentry->info('<b>Software Update</b> from version <b>'.$result['vCurrent'].'</b> to <b>'.$result['vNew'].'</b>');
    }

    if(function_exists('meldeInvalidateSchemaOpcache')) {
        meldeInvalidateSchemaOpcache();
    }
    elseif(function_exists('getExpectedSchemaVersion')) {
        getExpectedSchemaVersion(true);
    }

    require_once __DIR__.'/DatabaseManager.php';
    $postPullMgr = new DatabaseManager();
    $needRepair = !empty($result['updated']) || $postPullMgr->isSchemaOutdated(true);
    $result['needRepair'] = $needRepair;
    if(!$needRepair) {
        return $result;
    }

    require_once dirname(__DIR__).'/dbintegrity.php';
    try {
        ob_start();
        DBCheckIntegrity('repair');
        $reportHtml = ob_get_clean();
        $result['dbRepaired'] = true;
        if($captureReport) {
            $result['reportHtml'] = (string)$reportHtml;
        }
    }
    catch(Throwable $e) {
        $result['error'] = $e->getMessage();
    }
    return $result;
}
