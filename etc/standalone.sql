-- One database for a single shop, with no other OpenTHC services.
-- OpenTHC does not publish its schema, so this covers the tables the register uses.

CREATE TABLE IF NOT EXISTS auth_company (
	id varchar(26) PRIMARY KEY, name text NOT NULL, code text, stat int NOT NULL DEFAULT 200, flag int NOT NULL DEFAULT 0,
	cre text, cre_meta jsonb NOT NULL DEFAULT '{}', tz text NOT NULL DEFAULT 'America/Chicago', dsn text
);
CREATE TABLE IF NOT EXISTS auth_company_option ( id serial PRIMARY KEY, company_id varchar(26), key text UNIQUE NOT NULL, val jsonb );
CREATE TABLE IF NOT EXISTS base_option ( key text PRIMARY KEY, val jsonb );
CREATE TABLE IF NOT EXISTS auth_contact (
	id varchar(26) PRIMARY KEY, company_id varchar(26) REFERENCES auth_company, username text UNIQUE NOT NULL, password text NOT NULL,
	stat int NOT NULL DEFAULT 200, flag int NOT NULL DEFAULT 0, meta jsonb NOT NULL DEFAULT '{}'
);
CREATE TABLE IF NOT EXISTS license (
	id varchar(26) PRIMARY KEY, company_id varchar(26) REFERENCES auth_company, name text NOT NULL, code text, guid text, type text,
	stat int NOT NULL DEFAULT 200, flag int NOT NULL DEFAULT 0, hash text, address_full text, phone text, email text, meta jsonb NOT NULL DEFAULT '{}'
);
CREATE TABLE IF NOT EXISTS contact (
	id varchar(26) PRIMARY KEY, guid text UNIQUE, code text, altid text, hash text, type text, stat int NOT NULL DEFAULT 100, flag int NOT NULL DEFAULT 0,
	fullname text, email text, phone text, meta jsonb NOT NULL DEFAULT '{}', created_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE IF NOT EXISTS product_type ( id varchar(26) PRIMARY KEY, name text NOT NULL, mode text NOT NULL DEFAULT 'each' );
CREATE TABLE IF NOT EXISTS product (
	id varchar(26) PRIMARY KEY, license_id varchar(26) REFERENCES license, product_type_id varchar(26) REFERENCES product_type, name text NOT NULL,
	package_type text NOT NULL DEFAULT 'each', package_unit_qom numeric(12,4), package_unit_uom text, stat int NOT NULL DEFAULT 200,
	barcode text, has_hemp boolean -- null: nobody has said yet, so it can't be sold
);
ALTER TABLE product ADD COLUMN IF NOT EXISTS barcode text;
ALTER TABLE product ADD COLUMN IF NOT EXISTS has_hemp boolean;
CREATE INDEX IF NOT EXISTS product_barcode ON product (license_id, barcode);
CREATE TABLE IF NOT EXISTS variety ( id varchar(26) PRIMARY KEY, license_id varchar(26) REFERENCES license, name text NOT NULL );
CREATE TABLE IF NOT EXISTS inventory (
	id varchar(26) PRIMARY KEY, guid text NOT NULL, license_id varchar(26) NOT NULL REFERENCES license, product_id varchar(26) NOT NULL REFERENCES product,
	variety_id varchar(26) REFERENCES variety, stat int NOT NULL DEFAULT 200, flag int NOT NULL DEFAULT 0, qty numeric(12,3) NOT NULL DEFAULT 0 CHECK (qty >= 0),
	sell numeric(12,2), meta jsonb NOT NULL DEFAULT '{}', created_at timestamptz NOT NULL DEFAULT now(), UNIQUE (license_id, guid)
);
CREATE OR REPLACE VIEW inventory_full AS
	SELECT i.id, i.id AS inventory_id, i.guid, i.license_id, i.stat, i.flag, i.qty, i.sell, i.product_id, i.variety_id,
		p.name AS product_name, p.package_type, p.package_unit_qom, p.package_unit_uom, coalesce(v.name, '') AS variety_name,
		t.id AS product_type_id, t.name AS product_type_name, t.mode AS product_type_mode,
		p.barcode, p.has_hemp, i.created_at
	FROM inventory i JOIN product p ON p.id = i.product_id JOIN product_type t ON t.id = p.product_type_id LEFT JOIN variety v ON v.id = i.variety_id;
CREATE TABLE IF NOT EXISTS b2c_sale (
	id varchar(26) PRIMARY KEY, guid text, created_at timestamptz NOT NULL DEFAULT now(), license_id varchar(26) NOT NULL REFERENCES license,
	contact_id varchar(26), contact_id_client varchar(26), stat int NOT NULL DEFAULT 200, flag int NOT NULL DEFAULT 0, type text,
	item_count numeric(12,3), base_price numeric(12,2), full_price numeric(12,2), hash text, meta jsonb
);
CREATE INDEX IF NOT EXISTS b2c_sale_created_at ON b2c_sale (license_id, created_at);
CREATE TABLE IF NOT EXISTS b2c_sale_item (
	id varchar(26) PRIMARY KEY, guid text, b2c_sale_id varchar(26) NOT NULL REFERENCES b2c_sale, inventory_id varchar(26) NOT NULL REFERENCES inventory,
	uom text, unit_count numeric(12,3), unit_price numeric(12,2), base_price numeric(12,2), full_price numeric(12,2), sort int NOT NULL DEFAULT 0, hash text, meta jsonb
);
CREATE TABLE IF NOT EXISTS b2c_sale_item_adjust (
	id varchar(26) PRIMARY KEY, b2c_sale_id varchar(26) NOT NULL REFERENCES b2c_sale, b2c_sale_item_id varchar(26) NOT NULL REFERENCES b2c_sale_item,
	adjust_id varchar(26), name text, amount numeric(12,2), meta jsonb
);
CREATE TABLE IF NOT EXISTS b2c_sale_hold ( id serial PRIMARY KEY, guid text, contact_id varchar(26), type text, stat int, meta jsonb, created_at timestamptz NOT NULL DEFAULT now() );
