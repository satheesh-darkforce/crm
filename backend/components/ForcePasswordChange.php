<?php

namespace backend\components;

use Yii;
use yii\base\ActionEvent;
use yii\base\Application;
use yii\base\Behavior;

/**
 * After an admin sets or resets someone's password (user.force_password_change = 1),
 * that person must choose their own password before using the CRM: every page except
 * change-password, logout and the error page sends them to Change Password.
 * Attached to the application in backend/config/main.php.
 */
class ForcePasswordChange extends Behavior
{
    /** Routes that stay open while a password change is pending. */
    private const ALLOWED = ['site/change-password', 'site/logout', 'site/login', 'site/error'];

    public function events(): array
    {
        return [Application::EVENT_BEFORE_ACTION => 'check'];
    }

    public function check(ActionEvent $event): void
    {
        $user = Yii::$app->user;
        if ($user->isGuest || !$user->identity || (int) ($user->identity->force_password_change ?? 0) !== 1) {
            return;
        }
        if (in_array($event->action->uniqueId, self::ALLOWED, true)) {
            return;
        }
        $event->isValid = false;
        $request = Yii::$app->request;
        if ($request->isAjax) {
            Yii::$app->response->statusCode = 403;
            Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
            Yii::$app->response->data = ['success' => false, 'message' => 'Please set a new password first.'];
            return;
        }
        Yii::$app->session->setFlash('warning', 'Please choose your own password to continue.');
        Yii::$app->response->redirect(['/site/change-password']);
    }
}
