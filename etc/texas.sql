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
