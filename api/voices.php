<?php
declare(strict_types=1);

require __DIR__ . '/../lib.php';

face_json_out([
    'default' => basename(face_default_voice()),
    'voices' => face_list_voices(),
]);
