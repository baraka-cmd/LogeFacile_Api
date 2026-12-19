<?php

return [
    'disk' => env('OWNER_VERIFICATION_DISK', 'local'),
    'max_file_kilobytes' => (int) env('OWNER_VERIFICATION_MAX_FILE_KB', 5120),
    'max_documents_per_case' => (int) env('OWNER_VERIFICATION_MAX_DOCUMENTS', 20),
    'max_total_kilobytes' => (int) env('OWNER_VERIFICATION_MAX_TOTAL_KB', 51200),
    'clamav_binary' => env('OWNER_VERIFICATION_CLAMAV_BINARY'),
    'allowed_mimes' => ['image/jpeg', 'image/png', 'application/pdf'],
    'document_types' => [
        'identity_document' => [
            'label' => 'Pièce d’identité',
            'category' => 'identity',
            'required_for' => ['owner', 'mandatary'],
        ],
        'property_right_document' => [
            'label' => 'Justificatif du droit sur le logement',
            'category' => 'authority',
            'required_for' => ['owner'],
        ],
        'management_authorization' => [
            'label' => 'Mandat ou autorisation de gestion',
            'category' => 'authority',
            'required_for' => ['mandatary'],
        ],
        'additional_supporting_document' => [
            'label' => 'Document complémentaire',
            'category' => 'additional',
            'required_for' => [],
        ],
    ],
];
