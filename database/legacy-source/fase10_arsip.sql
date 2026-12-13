USE crm_kanban;
ALTER TABLE lists ADD COLUMN IF NOT EXISTS deleted_at DATETIME NULL DEFAULT NULL;
CREATE INDEX IF NOT EXISTS idx_lists_deleted_at ON lists (deleted_at);
ALTER TABLE cards ADD COLUMN IF NOT EXISTS deleted_at DATETIME NULL DEFAULT NULL;
CREATE INDEX IF NOT EXISTS idx_cards_deleted_at ON cards (deleted_at);
