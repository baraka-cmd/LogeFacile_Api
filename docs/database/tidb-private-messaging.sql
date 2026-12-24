-- LogeFacile private owner/tenant messaging
-- Apply once to the production TiDB database before testing /api/v1/conversations.
-- Safe to re-run: CREATE TABLE IF NOT EXISTS is used throughout.
-- Take a database backup before applying production DDL.

CREATE TABLE IF NOT EXISTS conversations (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    tenant_id BIGINT UNSIGNED NOT NULL,
    owner_id BIGINT UNSIGNED NOT NULL,
    last_message_id BIGINT UNSIGNED NULL,
    last_message_at TIMESTAMP NULL DEFAULT NULL,
    context_listing_id BIGINT UNSIGNED NULL,
    context_visit_id BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY conversations_uuid_unique (uuid),
    UNIQUE KEY conversations_tenant_owner_unique (tenant_id, owner_id),
    KEY conversations_tenant_last_message_idx (tenant_id, last_message_at),
    KEY conversations_owner_last_message_idx (owner_id, last_message_at),
    CONSTRAINT conversations_tenant_fk FOREIGN KEY (tenant_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT conversations_owner_fk FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT conversations_listing_fk FOREIGN KEY (context_listing_id) REFERENCES annonces(id) ON DELETE SET NULL,
    CONSTRAINT conversations_visit_fk FOREIGN KEY (context_visit_id) REFERENCES visits(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS conversation_participants (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    conversation_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    joined_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_read_at TIMESTAMP NULL DEFAULT NULL,
    is_archived TINYINT(1) NOT NULL DEFAULT 0,
    is_muted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY conversation_participants_conversation_user_unique (conversation_id, user_id),
    KEY cp_user_archived_conv_idx (user_id, is_archived, conversation_id),
    CONSTRAINT conversation_participants_conversation_fk FOREIGN KEY (conversation_id) REFERENCES conversations(id) ON DELETE CASCADE,
    CONSTRAINT conversation_participants_user_fk FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS messages (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    conversation_id BIGINT UNSIGNED NOT NULL,
    sender_id BIGINT UNSIGNED NOT NULL,
    body TEXT NOT NULL,
    listing_id BIGINT UNSIGNED NULL,
    visit_id BIGINT UNSIGNED NULL,
    message_type VARCHAR(20) NOT NULL DEFAULT 'text',
    idempotency_key CHAR(36) NULL,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY messages_uuid_unique (uuid),
    UNIQUE KEY messages_idempotency_unique (conversation_id, sender_id, idempotency_key),
    KEY messages_conversation_id_idx (conversation_id, id),
    KEY messages_conversation_created_idx (conversation_id, created_at),
    CONSTRAINT messages_conversation_fk FOREIGN KEY (conversation_id) REFERENCES conversations(id) ON DELETE CASCADE,
    CONSTRAINT messages_sender_fk FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT messages_listing_fk FOREIGN KEY (listing_id) REFERENCES annonces(id) ON DELETE SET NULL,
    CONSTRAINT messages_visit_fk FOREIGN KEY (visit_id) REFERENCES visits(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Verify after execution:
SHOW TABLES LIKE 'conversations';
SHOW TABLES LIKE 'conversation_participants';
SHOW TABLES LIKE 'messages';
SHOW COLUMNS FROM conversations;
SHOW COLUMNS FROM conversation_participants;
SHOW COLUMNS FROM messages;
