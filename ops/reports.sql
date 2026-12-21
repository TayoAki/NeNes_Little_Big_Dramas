CREATE TABLE IF NOT EXISTS series_reports (
 series_id bigint PRIMARY KEY, total bigint NOT NULL, finished bigint NOT NULL,
 eligible bigint NOT NULL, returned bigint NOT NULL, updated_at timestamp NOT NULL
);
