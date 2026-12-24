<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Deployment failure notification
    |--------------------------------------------------------------------------
    |
    | deploy/bin/deploy-from-github.sh runs `deploy:notify-failure` (from the previous release) after it has rolled a
    | failed deployment back, and `deploy:notify-ownership` after a successful deployment had to fix the owner of files
    | in the site directory. Both email these addresses. Comma separated in the environment. Leave it empty to send
    | nothing.
    |
    */

    'failure_notify_emails' => array_values(array_filter(array_map('trim', explode(',', (string) env('DEPLOY_FAILURE_NOTIFY_EMAILS', ''))))),

];
