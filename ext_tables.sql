CREATE TABLE tx_uepagequality_result (
    uid int(11) UNSIGNED NOT NULL AUTO_INCREMENT,
    pid int(11) DEFAULT '0' NOT NULL,
    tstamp int(11) UNSIGNED DEFAULT '0' NOT NULL,
    crdate int(11) UNSIGNED DEFAULT '0' NOT NULL,

    page_uid int(11) UNSIGNED DEFAULT '0' NOT NULL,
    sys_language_uid int(11) DEFAULT '0' NOT NULL,
    page_tstamp int(11) UNSIGNED DEFAULT '0' NOT NULL,

    score_seo smallint(5) UNSIGNED DEFAULT '0' NOT NULL,
    score_geo smallint(5) UNSIGNED DEFAULT '0' NOT NULL,
    score_accessibility smallint(5) UNSIGNED DEFAULT '0' NOT NULL,
    problem_count smallint(5) UNSIGNED DEFAULT '0' NOT NULL,
    notice_count smallint(5) UNSIGNED DEFAULT '0' NOT NULL,
    error_count smallint(5) UNSIGNED DEFAULT '0' NOT NULL,
    rendered_from_preview tinyint(1) UNSIGNED DEFAULT '0' NOT NULL,
    results mediumtext,
    snippet mediumtext,
    resolved_url varchar(2048) DEFAULT '' NOT NULL,
    canonical_url varchar(2048) DEFAULT '' NOT NULL,
    timings text,

    PRIMARY KEY (uid),
    KEY parent (pid),
    UNIQUE KEY page_language (page_uid, sys_language_uid)
);

CREATE TABLE tx_uepagequality_ratelimit (
    uid int(11) UNSIGNED NOT NULL AUTO_INCREMENT,
    pid int(11) DEFAULT '0' NOT NULL,

    identifier varchar(120) DEFAULT '' NOT NULL,
    hits int(11) UNSIGNED DEFAULT '0' NOT NULL,
    expires int(11) UNSIGNED DEFAULT '0' NOT NULL,

    PRIMARY KEY (uid),
    UNIQUE KEY identifier (identifier),
    KEY expires (expires)
);

CREATE TABLE pages (
    tx_uepagequality_focus_keyphrase varchar(255) DEFAULT '' NOT NULL,
    tx_uepagequality_cornerstone tinyint(1) UNSIGNED DEFAULT '0' NOT NULL
);

CREATE TABLE tx_uepagequality_metrics (
    uid int(11) UNSIGNED NOT NULL AUTO_INCREMENT,
    pid int(11) DEFAULT '0' NOT NULL,
    tstamp int(11) UNSIGNED DEFAULT '0' NOT NULL,
    crdate int(11) UNSIGNED DEFAULT '0' NOT NULL,

    page_uid int(11) UNSIGNED DEFAULT '0' NOT NULL,
    sys_language_uid int(11) DEFAULT '0' NOT NULL,
    url varchar(2048) DEFAULT '' NOT NULL,
    period_start varchar(10) DEFAULT '' NOT NULL,
    period_end varchar(10) DEFAULT '' NOT NULL,

    matomo_pageviews int(11) UNSIGNED DEFAULT '0' NOT NULL,
    matomo_entries int(11) UNSIGNED DEFAULT '0' NOT NULL,
    matomo_avg_time int(11) UNSIGNED DEFAULT '0' NOT NULL,
    matomo_previous_pageviews int(11) UNSIGNED DEFAULT '0' NOT NULL,
    matomo_previous_entries int(11) UNSIGNED DEFAULT '0' NOT NULL,
    matomo_previous_avg_time int(11) UNSIGNED DEFAULT '0' NOT NULL,
    matomo_has_previous tinyint(1) UNSIGNED DEFAULT '0' NOT NULL,
    matomo_fetched_at int(11) UNSIGNED DEFAULT '0' NOT NULL,

    search_clicks int(11) UNSIGNED DEFAULT '0' NOT NULL,
    search_impressions int(11) UNSIGNED DEFAULT '0' NOT NULL,
    search_ctr double(11,6) DEFAULT '0.000000' NOT NULL,
    search_position double(11,4) DEFAULT '0.0000' NOT NULL,
    search_previous_clicks int(11) UNSIGNED DEFAULT '0' NOT NULL,
    search_previous_impressions int(11) UNSIGNED DEFAULT '0' NOT NULL,
    search_previous_ctr double(11,6) DEFAULT '0.000000' NOT NULL,
    search_previous_position double(11,4) DEFAULT '0.0000' NOT NULL,
    search_queries_json mediumtext,
    search_has_previous tinyint(1) UNSIGNED DEFAULT '0' NOT NULL,
    search_console_fetched_at int(11) UNSIGNED DEFAULT '0' NOT NULL,

    fetched_at int(11) UNSIGNED DEFAULT '0' NOT NULL,
    matomo_status varchar(20) DEFAULT '' NOT NULL,
    search_console_status varchar(20) DEFAULT '' NOT NULL,
    matomo_error varchar(500) DEFAULT '' NOT NULL,
    search_console_error varchar(500) DEFAULT '' NOT NULL,
    canonical_elsewhere tinyint(1) UNSIGNED DEFAULT '0' NOT NULL,

    PRIMARY KEY (uid),
    KEY parent (pid),
    UNIQUE KEY page_language_period (page_uid, sys_language_uid, period_start, period_end),
    KEY page_language (page_uid, sys_language_uid),
    KEY period_end (period_end)
);
