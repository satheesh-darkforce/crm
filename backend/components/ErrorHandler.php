<?php

namespace backend\components;

use Yii;
use yii\web\Response;

/**
 * Backend error handler.
 *
 * When the database is unreachable, the normal error flow cannot help: in
 * debug mode Yii shows the raw exception page, and in production the
 * site/error action renders inside layouts that query the DB again. Instead,
 * connection failures render a standalone "connection lost" page (HTTP 503)
 * that has no DB, layout or asset-bundle dependencies. All other exceptions
 * fall through to the default handling.
 */
class ErrorHandler extends \yii\web\ErrorHandler
{
    /** MySQL client/server error codes that mean "cannot reach / log in to the DB". */
    private const CONNECTION_ERROR_CODES = [1044, 1045, 1049, 2002, 2003, 2005, 2006, 2013];

    /** @var string view file rendered for connection failures */
    public $dbErrorView = '@backend/views/site/db-error.php';

    /**
     * A field posted in the wrong shape (a list where text is expected: name[]=x) makes
     * string code fail with "Array to string conversion" or "array given". That is bad
     * input, not a server fault: answer 400 with a plain message instead of a 500 page.
     * The original error is still logged (as a warning) in case it is a real bug.
     */
    public function handleException($exception)
    {
        if ($this->isMalformedInput($exception)) {
            Yii::warning('Malformed input: ' . get_class($exception) . ': ' . $exception->getMessage()
                . ' at ' . $exception->getFile() . ':' . $exception->getLine(), __METHOD__);
            $exception = new \yii\web\BadRequestHttpException(
                'Some of the submitted fields were in the wrong format. Reload the page and try again.', 0, $exception);
        }
        parent::handleException($exception);
    }

    protected function isMalformedInput($exception): bool
    {
        if (!Yii::$app || !Yii::$app->has('request') || !Yii::$app->getRequest() instanceof \yii\web\Request) {
            return false;
        }
        $msg = $exception->getMessage();
        return ($exception instanceof \TypeError && str_contains($msg, 'array given'))
            || ($exception instanceof \yii\base\ErrorException && str_contains($msg, 'Array to string conversion'));
    }

    protected function renderException($exception)
    {
        if (!$this->isDbConnectionError($exception)) {
            parent::renderException($exception);
            return;
        }

        $response = Yii::$app->has('response') ? Yii::$app->getResponse() : new Response();
        $response->setStatusCode(503);
        $response->headers->set('Retry-After', '30');

        $request = Yii::$app->has('request') ? Yii::$app->getRequest() : null;
        if ($request instanceof \yii\web\Request && $request->getIsAjax()) {
            $response->format = Response::FORMAT_JSON;
            $response->data   = [
                'success' => false,
                'error'   => 'db_connection_lost',
                'message' => 'Database connection lost. Please try again shortly.',
            ];
        } else {
            $response->format = Response::FORMAT_HTML;
            $response->data   = $this->renderFile($this->dbErrorView, ['exception' => $exception]);
        }

        $response->send();
    }

    /**
     * True when the exception (or any exception it wraps) is a failure to
     * open the DB connection, as opposed to a bad query on a live connection.
     */
    protected function isDbConnectionError($exception): bool
    {
        for ($e = $exception; $e !== null; $e = $e->getPrevious()) {
            if (!$e instanceof \yii\db\Exception && !$e instanceof \PDOException) {
                continue;
            }

            if (preg_match('/SQLSTATE\[[^\]]+\]\s*\[(\d+)\]/', $e->getMessage(), $m)
                && in_array((int) $m[1], self::CONNECTION_ERROR_CODES, true)) {
                return true;
            }

            $info = $e instanceof \PDOException ? $e->errorInfo : ($e->errorInfo ?? null);
            if (is_array($info) && isset($info[1]) && in_array((int) $info[1], self::CONNECTION_ERROR_CODES, true)) {
                return true;
            }

            // A DB exception while the connection never opened is a connection failure.
            if (Yii::$app && Yii::$app->has('db', true) && Yii::$app->db->pdo === null) {
                return true;
            }
        }

        return false;
    }
}
