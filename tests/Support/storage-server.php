<?php

declare(strict_types=1);

// A stand-in for object storage, run with `php -S`. It answers a PUT with an ETag made from the
// body it received, so a test can tell that the whole body arrived.
if ($_SERVER['REQUEST_METHOD'] !== 'PUT') {
    http_response_code(405);

    return;
}

header('ETag: "'.md5((string) file_get_contents('php://input')).'"');
