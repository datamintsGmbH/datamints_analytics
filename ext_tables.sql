CREATE TABLE tx_analytics_event (
	uid int(11) NOT NULL auto_increment,
	request_time int(11) unsigned NOT NULL DEFAULT 0,
	site_identifier varchar(255) NOT NULL DEFAULT '',
	page_id int(11) unsigned NOT NULL DEFAULT 0,
	language_uid int(11) NOT NULL DEFAULT 0,
	url_path varchar(2048) NOT NULL DEFAULT '',
	visitor_hash char(64) NOT NULL DEFAULT '',
	stable_visitor_hash char(64) NOT NULL DEFAULT '',
	referrer_host varchar(255) DEFAULT NULL,
	referrer_type varchar(20) NOT NULL DEFAULT 'direct',
	device_type varchar(10) NOT NULL DEFAULT 'desktop',
	browser varchar(10) NOT NULL DEFAULT 'other',
	content_namespace varchar(100) DEFAULT NULL,
	content_identifier varchar(255) DEFAULT NULL,
	is_bot tinyint(1) unsigned NOT NULL DEFAULT 0,
	engaged_ms int(11) unsigned DEFAULT NULL,
	max_scroll tinyint(3) unsigned DEFAULT NULL,
	beacon_matched tinyint(1) unsigned NOT NULL DEFAULT 0,

	PRIMARY KEY (uid),
	KEY site_day (site_identifier, request_time),
	KEY page_day (page_id, request_time),
	KEY match_lookup (page_id, visitor_hash, request_time)
);

CREATE TABLE tx_analytics_custom_event (
	uid int(11) NOT NULL auto_increment,
	event_uid int(11) unsigned NOT NULL DEFAULT 0,
	site_identifier varchar(255) NOT NULL DEFAULT '',
	category varchar(40) NOT NULL DEFAULT '',
	name varchar(40) NOT NULL DEFAULT '',
	created int(11) unsigned NOT NULL DEFAULT 0,

	PRIMARY KEY (uid),
	KEY event (event_uid),
	KEY site_created (site_identifier, created)
);

CREATE TABLE tx_analytics_summary_page (
	uid int(11) NOT NULL auto_increment,
	day int(11) unsigned NOT NULL DEFAULT 0,
	site_identifier varchar(255) NOT NULL DEFAULT '',
	page_id int(11) unsigned NOT NULL DEFAULT 0,
	language_uid int(11) NOT NULL DEFAULT 0,
	content_namespace varchar(100) DEFAULT NULL,
	content_identifier varchar(255) DEFAULT NULL,
	url_path varchar(2048) NOT NULL DEFAULT '',
	pageviews int(11) unsigned NOT NULL DEFAULT 0,
	unique_visitors int(11) unsigned NOT NULL DEFAULT 0,
	engaged_views int(11) unsigned NOT NULL DEFAULT 0,
	engaged_ms_sum bigint(20) unsigned NOT NULL DEFAULT 0,
	engaged_ms_median int(11) unsigned NOT NULL DEFAULT 0,
	scroll_25 int(11) unsigned NOT NULL DEFAULT 0,
	scroll_50 int(11) unsigned NOT NULL DEFAULT 0,
	scroll_75 int(11) unsigned NOT NULL DEFAULT 0,
	scroll_100 int(11) unsigned NOT NULL DEFAULT 0,
	measured_visitors int(11) unsigned NOT NULL DEFAULT 0,

	PRIMARY KEY (uid),
	KEY day_site_page (day, site_identifier, page_id),
	KEY page_day (page_id, day),
	KEY site_day_page (site_identifier, day, page_id, pageviews, measured_visitors)
);

CREATE TABLE tx_analytics_summary_referrer (
	uid int(11) NOT NULL auto_increment,
	day int(11) unsigned NOT NULL DEFAULT 0,
	site_identifier varchar(255) NOT NULL DEFAULT '',
	page_id int(11) unsigned NOT NULL DEFAULT 0,
	referrer_type varchar(20) NOT NULL DEFAULT '',
	referrer_host varchar(255) DEFAULT NULL,
	hits int(11) unsigned NOT NULL DEFAULT 0,

	PRIMARY KEY (uid),
	KEY day_site_page (day, site_identifier, page_id),
	KEY page_day (page_id, day),
	KEY site_type_day (site_identifier, referrer_type, day, page_id, hits)
);

CREATE TABLE tx_analytics_summary_device (
	uid int(11) NOT NULL auto_increment,
	day int(11) unsigned NOT NULL DEFAULT 0,
	site_identifier varchar(255) NOT NULL DEFAULT '',
	page_id int(11) unsigned NOT NULL DEFAULT 0,
	device_type varchar(10) NOT NULL DEFAULT '',
	hits int(11) unsigned NOT NULL DEFAULT 0,

	PRIMARY KEY (uid),
	KEY day_site_page (day, site_identifier, page_id),
	KEY page_day (page_id, day),
	KEY site_day_device (site_identifier, day, device_type, hits)
);

CREATE TABLE tx_analytics_summary_browser (
	uid int(11) NOT NULL auto_increment,
	day int(11) unsigned NOT NULL DEFAULT 0,
	site_identifier varchar(255) NOT NULL DEFAULT '',
	page_id int(11) unsigned NOT NULL DEFAULT 0,
	browser varchar(10) NOT NULL DEFAULT '',
	hits int(11) unsigned NOT NULL DEFAULT 0,

	PRIMARY KEY (uid),
	KEY day_site_page (day, site_identifier, page_id),
	KEY page_day (page_id, day),
	KEY site_day_browser (site_identifier, day, browser, hits)
);

CREATE TABLE tx_analytics_summary_language (
	uid int(11) NOT NULL auto_increment,
	day int(11) unsigned NOT NULL DEFAULT 0,
	site_identifier varchar(255) NOT NULL DEFAULT '',
	page_id int(11) unsigned NOT NULL DEFAULT 0,
	language_uid int(11) NOT NULL DEFAULT 0,
	hits int(11) unsigned NOT NULL DEFAULT 0,

	PRIMARY KEY (uid),
	KEY day_site_page (day, site_identifier, page_id),
	KEY page_day (page_id, day)
);

CREATE TABLE tx_analytics_summary_bounce (
	uid int(11) NOT NULL auto_increment,
	day int(11) unsigned NOT NULL DEFAULT 0,
	site_identifier varchar(255) NOT NULL DEFAULT '',
	page_id int(11) unsigned NOT NULL DEFAULT 0,
	sessions int(11) unsigned NOT NULL DEFAULT 0,
	bounces int(11) unsigned NOT NULL DEFAULT 0,
	sessions_measured int(11) unsigned NOT NULL DEFAULT 0,
	bounces_measured int(11) unsigned NOT NULL DEFAULT 0,
	bounces_engaged int(11) unsigned NOT NULL DEFAULT 0,

	PRIMARY KEY (uid),
	KEY day_site_page (day, site_identifier, page_id),
	KEY page_day (page_id, day)
);

CREATE TABLE tx_analytics_summary_custom_event (
	uid int(11) NOT NULL auto_increment,
	day int(11) unsigned NOT NULL DEFAULT 0,
	site_identifier varchar(255) NOT NULL DEFAULT '',
	page_id int(11) unsigned NOT NULL DEFAULT 0,
	category varchar(40) NOT NULL DEFAULT '',
	name varchar(40) NOT NULL DEFAULT '',
	hits int(11) unsigned NOT NULL DEFAULT 0,
	unique_visitors int(11) unsigned NOT NULL DEFAULT 0,

	PRIMARY KEY (uid),
	KEY day_site (day, site_identifier),
	KEY site_page_day (site_identifier, page_id, day),
	KEY site_day_event (site_identifier, day, category, name, page_id, hits, unique_visitors)
);

CREATE TABLE tx_analytics_summary_visitor_type (
	uid int(11) NOT NULL auto_increment,
	day int(11) unsigned NOT NULL DEFAULT 0,
	site_identifier varchar(255) NOT NULL DEFAULT '',
	page_id int(11) unsigned NOT NULL DEFAULT 0,
	visitor_type varchar(10) NOT NULL DEFAULT '',
	hits int(11) unsigned NOT NULL DEFAULT 0,

	PRIMARY KEY (uid),
	KEY day_site_page (day, site_identifier, page_id),
	KEY page_day (page_id, day)
);

CREATE TABLE tx_analytics_summary_site (
	uid int(11) NOT NULL auto_increment,
	day int(11) unsigned NOT NULL DEFAULT 0,
	site_identifier varchar(255) NOT NULL DEFAULT '',
	pageviews int(11) unsigned NOT NULL DEFAULT 0,
	unique_visitors int(11) unsigned NOT NULL DEFAULT 0,
	measured_visitors int(11) unsigned NOT NULL DEFAULT 0,
	engaged_views int(11) unsigned NOT NULL DEFAULT 0,
	event_visitors int(11) unsigned NOT NULL DEFAULT 0,

	PRIMARY KEY (uid),
	KEY day_site (day, site_identifier)
);

CREATE TABLE tx_analytics_summary_traffic (
	uid int(11) NOT NULL auto_increment,
	day int(11) unsigned NOT NULL DEFAULT 0,
	site_identifier varchar(255) NOT NULL DEFAULT '',
	page_id int(11) unsigned NOT NULL DEFAULT 0,
	is_bot tinyint(1) unsigned NOT NULL DEFAULT 0,
	hits int(11) unsigned NOT NULL DEFAULT 0,

	PRIMARY KEY (uid),
	KEY day_site_page (day, site_identifier, page_id),
	KEY page_day (page_id, day),
	KEY site_day_bot (site_identifier, day, is_bot, hits)
);

CREATE TABLE tx_analytics_summary_transition (
	uid int(11) NOT NULL auto_increment,
	day int(11) unsigned NOT NULL DEFAULT 0,
	site_identifier varchar(255) NOT NULL DEFAULT '',
	from_page_id int(11) unsigned NOT NULL DEFAULT 0,
	to_page_id int(11) unsigned NOT NULL DEFAULT 0,
	hits int(11) unsigned NOT NULL DEFAULT 0,

	PRIMARY KEY (uid),
	KEY day_site_from (day, site_identifier, from_page_id),
	KEY from_day (from_page_id, day)
);

CREATE TABLE tx_analytics_visitor_seen (
	site_identifier varchar(255) NOT NULL DEFAULT '',
	stable_visitor_hash char(64) NOT NULL DEFAULT '',
	first_seen_day int(11) unsigned NOT NULL DEFAULT 0,
	last_seen_day int(11) unsigned NOT NULL DEFAULT 0,

	PRIMARY KEY (site_identifier, stable_visitor_hash)
);

CREATE TABLE tx_analytics_gsc_site (
	uid int(11) NOT NULL auto_increment,
	day int(11) unsigned NOT NULL DEFAULT 0,
	site_identifier varchar(255) NOT NULL DEFAULT '',
	device_type varchar(10) NOT NULL DEFAULT '',
	clicks int(11) unsigned NOT NULL DEFAULT 0,
	impressions int(11) unsigned NOT NULL DEFAULT 0,
	position_sum decimal(14,2) unsigned NOT NULL DEFAULT 0.00,

	PRIMARY KEY (uid),
	KEY day_site (day, site_identifier)
);

CREATE TABLE tx_analytics_gsc_page (
	uid int(11) NOT NULL auto_increment,
	day int(11) unsigned NOT NULL DEFAULT 0,
	site_identifier varchar(255) NOT NULL DEFAULT '',
	page_id int(11) unsigned NOT NULL DEFAULT 0,
	clicks int(11) unsigned NOT NULL DEFAULT 0,
	impressions int(11) unsigned NOT NULL DEFAULT 0,
	position_sum decimal(14,2) unsigned NOT NULL DEFAULT 0.00,

	PRIMARY KEY (uid),
	KEY day_site_page (day, site_identifier, page_id),
	KEY page_day (page_id, day),
	KEY site_day (site_identifier, day, page_id, clicks, impressions, position_sum)
);

CREATE TABLE tx_analytics_gsc_query (
	uid int(11) NOT NULL auto_increment,
	day int(11) unsigned NOT NULL DEFAULT 0,
	site_identifier varchar(255) NOT NULL DEFAULT '',
	page_id int(11) unsigned NOT NULL DEFAULT 0,
	query varchar(255) NOT NULL DEFAULT '',
	clicks int(11) unsigned NOT NULL DEFAULT 0,
	impressions int(11) unsigned NOT NULL DEFAULT 0,
	position_sum decimal(14,2) unsigned NOT NULL DEFAULT 0.00,

	PRIMARY KEY (uid),
	KEY day_site_page (day, site_identifier, page_id),
	KEY page_day (page_id, day)
);

CREATE TABLE tx_analytics_gsc_url_map (
	uid int(11) NOT NULL auto_increment,
	site_identifier varchar(255) NOT NULL DEFAULT '',
	url varchar(2048) NOT NULL DEFAULT '',
	url_hash char(32) NOT NULL DEFAULT '',
	page_id int(11) unsigned NOT NULL DEFAULT 0,
	content_namespace varchar(100) DEFAULT NULL,
	content_identifier varchar(255) DEFAULT NULL,
	resolved_at int(11) unsigned NOT NULL DEFAULT 0,

	PRIMARY KEY (uid),
	UNIQUE KEY site_url_hash (site_identifier, url_hash)
);

CREATE TABLE tx_analytics_gsc_import_state (
	site_identifier varchar(255) NOT NULL DEFAULT '',
	backfill_completed_until int(11) unsigned NOT NULL DEFAULT 0,

	PRIMARY KEY (site_identifier)
);
