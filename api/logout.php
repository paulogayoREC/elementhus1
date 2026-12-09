<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

require_post();
require_csrf();

clear_authenticated_session();

json_response([
    'ok' => true,
    'message' => 'Você saiu da sua conta.',
    'csrfToken' => csrf_token(),
    'user' => null,
]);
