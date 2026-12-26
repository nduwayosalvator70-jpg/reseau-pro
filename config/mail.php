<?php

function sendEmail($to, $subject, $body) {

    $log = [
        "to" => $to,
        "subject" => $subject,
        "body" => $body,
        "date" => date("Y-m-d H:i:s")
    ];

    file_put_contents(
        __DIR__ . "/mail_log.json",
        json_encode($log, JSON_PRETTY_PRINT) . PHP_EOL,
        FILE_APPEND
    );

    return true;
}