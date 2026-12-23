<?php

return [
    'disk' => env('LOGEFACILE_BACKUP_DISK', 'local'),
    'dump_binary' => env('LOGEFACILE_BACKUP_DUMP_BINARY'),
    'mysql_binary' => env('LOGEFACILE_BACKUP_MYSQL_BINARY'),
    'job_timeout' => (int) env('LOGEFACILE_BACKUP_JOB_TIMEOUT', 3600),
    'allow_local_disk_in_production' => (bool) env('LOGEFACILE_BACKUP_ALLOW_LOCAL_PRODUCTION', false),
    'chunk_bytes' => 1024 * 1024,
    'work_directory' => storage_path('app/private/backup-work'),
    'key_id' => env('LOGEFACILE_BACKUP_ACTIVE_KEY_ID', 'v1'),
    'key' => env('LOGEFACILE_BACKUP_KEY'),
    'key_ring' => json_decode((string) env('LOGEFACILE_BACKUP_KEY_RING', '{}'), true) ?: [],
    'file_disks' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('LOGEFACILE_BACKUP_FILE_DISKS', 'public,local')),
    ))),
    'restore' => [
        'host' => env('LOGEFACILE_BACKUP_RESTORE_HOST'),
        'port' => env('LOGEFACILE_BACKUP_RESTORE_PORT', 3306),
        'username' => env('LOGEFACILE_BACKUP_RESTORE_USERNAME'),
        'password' => env('LOGEFACILE_BACKUP_RESTORE_PASSWORD'),
        'database_prefix' => env('LOGEFACILE_BACKUP_RESTORE_DATABASE_PREFIX', 'lf_restore_'),
        'allow_primary_credentials_in_local' => (bool) env('LOGEFACILE_BACKUP_RESTORE_LOCAL', true),
    ],
];
