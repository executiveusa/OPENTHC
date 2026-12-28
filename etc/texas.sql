-- Texas lot facts and sale checks. Run once in each company database.
-- Keep texas_sale_check rows for at least three years (25 TAC 300).

CREATE TABLE IF NOT EXISTS texas_lot (
	id varchar(26) PRIMARY KEY,
	inventory_id varchar(26) NOT NULL UNIQUE,
	lot_code varchar(64) NOT NULL,
	coa_url text,
	d9_pct numeric(7,4),
	thca_pct numeric(7,4),
	thc_mg_container numeric(10,3),
	delta8_added boolean NOT NULL DEFAULT false,
	recalled_at timestamptz
);

CREATE TABLE IF NOT EXISTS texas_sale_check (
	id varchar(26) PRIMARY KEY,
	created_at timestamptz NOT NULL DEFAULT now(),
	license_id varchar(26) NOT NULL,
	contact_id varchar(26),
	b2c_sale_id varchar(26),
	stop_list jsonb NOT NULL
);
CREATE INDEX IF NOT EXISTS texas_sale_check_created_at ON texas_sale_check (license_id, created_at);

CREATE TABLE IF NOT EXISTS texas_refund (
	id varchar(26) PRIMARY KEY,
	created_at timestamptz NOT NULL DEFAULT now(),
	license_id varchar(26) NOT NULL,
	contact_id varchar(26),
	b2c_sale_id varchar(26) NOT NULL,
	payment_type text NOT NULL,
	reason text NOT NULL
);
CREATE INDEX IF NOT EXISTS texas_refund_created_at ON texas_refund (license_id, created_at);

CREATE TABLE IF NOT EXISTS texas_refund_item (
	id varchar(26) PRIMARY KEY,
	texas_refund_id varchar(26) NOT NULL REFERENCES texas_refund,
	b2c_sale_item_id varchar(26) NOT NULL,
	unit_count numeric(12,3) NOT NULL CHECK (unit_count > 0),
	amount numeric(12,2) NOT NULL,
	tax numeric(12,2) NOT NULL,
	restocked boolean NOT NULL
);
CREATE INDEX IF NOT EXISTS texas_refund_item_sale_item ON texas_refund_item (b2c_sale_item_id);

ALTER TABLE texas_lot ADD COLUMN IF NOT EXISTS coa_expires date;

-- The lab reports themselves, because links stop working. A new upload is added, never written over: keep three years.
CREATE TABLE IF NOT EXISTS texas_lot_file (
	id varchar(26) PRIMARY KEY,
	created_at timestamptz NOT NULL DEFAULT now(),
	inventory_id varchar(26) NOT NULL,
	lot_code varchar(64) NOT NULL,
	mime text NOT NULL,
	body bytea NOT NULL
);
CREATE INDEX IF NOT EXISTS texas_lot_file_inventory ON texas_lot_file (inventory_id, created_at);

-- What was handed over, when and by whom. The hash shows if a copy was changed later.
CREATE TABLE IF NOT EXISTS texas_packet (
	id varchar(26) PRIMARY KEY,
	created_at timestamptz NOT NULL DEFAULT now(),
	license_id varchar(26) NOT NULL,
	contact_id varchar(26),
	recipient text NOT NULL,
	month_count int NOT NULL,
	over_federal int NOT NULL,
	sha256 text NOT NULL
);
