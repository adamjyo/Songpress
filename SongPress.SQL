-- SongPress.SQL
-- The SongPress database library. The plugin reads this file on activation and on every update, and
-- WordPress's dbDelta() adds anything missing, so a new column here reaches every site without losing data.
--
-- Placeholders: {prefix} is the WordPress table prefix, {charset} the site's character set.
-- Format rules for dbDelta: one field per line, two spaces after PRIMARY KEY, statements end with a semicolon.
--
-- There is no limit on authors, performers, producers or publishers. They are rows in songpress_credits,
-- not columns, so a song with 14 writers just has 14 rows. Adding a person never changes the tables.

CREATE TABLE {prefix}songpress_families (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  family_no int(10) unsigned NOT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY family_no (family_no)
) {charset};

-- serial is 0012 for the original work (version_no 0) and 0012-01, 0012-02... for its versions.
-- Release information (artist, album, release date, ISRC, links) belongs to versions, not to the original.
CREATE TABLE {prefix}songpress_songs (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  family_id bigint(20) unsigned NOT NULL,
  version_no smallint(5) unsigned NOT NULL DEFAULT 0,
  rollup tinyint(1) unsigned NOT NULL DEFAULT 0,
  own_writers tinyint(1) unsigned NOT NULL DEFAULT 0,
  own_keys varchar(500) NOT NULL DEFAULT '',
  serial varchar(16) NOT NULL,
  title varchar(255) NOT NULL DEFAULT '',
  alt_titles text NULL,
  status varchar(24) NOT NULL DEFAULT 'idea',
  stage varchar(40) NOT NULL DEFAULT '',
  work_type varchar(16) NOT NULL DEFAULT '',
  writing_date varchar(32) NOT NULL DEFAULT '',
  musical_key varchar(16) NOT NULL DEFAULT '',
  tempo varchar(16) NOT NULL DEFAULT '',
  time_signature varchar(16) NOT NULL DEFAULT '',
  genre varchar(64) NOT NULL DEFAULT '',
  artist varchar(191) NOT NULL DEFAULT '',
  album varchar(191) NOT NULL DEFAULT '',
  release_title varchar(191) NOT NULL DEFAULT '',
  release_date varchar(32) NOT NULL DEFAULT '',
  scheduled_at varchar(19) NOT NULL DEFAULT '',
  copyright_date varchar(32) NOT NULL DEFAULT '',
  production_date varchar(32) NOT NULL DEFAULT '',
  format varchar(64) NOT NULL DEFAULT '',
  version_deal varchar(16) NOT NULL DEFAULT '',
  version_pubs longtext NULL,
  rec_owner varchar(191) NOT NULL DEFAULT '',
  license_info varchar(191) NOT NULL DEFAULT '',
  license_end varchar(10) NOT NULL DEFAULT '',
  style varchar(128) NOT NULL DEFAULT '',
  themes varchar(255) NOT NULL DEFAULT '',
  ai_prompt text NULL,
  art_prompt text NULL,
  lyrics longtext NULL,
  chords_lyrics longtext NULL,
  chordpro longtext NULL,
  story longtext NULL,
  notes longtext NULL,
  audio_url text NULL,
  art_id bigint(20) unsigned NULL,
  audio_id bigint(20) unsigned NULL,
  art_url text NULL,
  owner_id bigint(20) unsigned NOT NULL DEFAULT 0,
  revision int(10) unsigned NOT NULL DEFAULT 0,
  legacy_id bigint(20) unsigned NULL,
  legacy_outside_serial varchar(64) NOT NULL DEFAULT '',
  artist_id bigint(20) unsigned NOT NULL DEFAULT 0,
  archived_at datetime NULL,
  share_token varchar(32) NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY archived_at (archived_at),
  KEY artist_id (artist_id),
  UNIQUE KEY share_token (share_token),
  UNIQUE KEY serial (serial),
  UNIQUE KEY family_version (family_id,version_no),
  KEY title (title(100)),
  KEY status (status),
  KEY owner_id (owner_id),
  KEY legacy_id (legacy_id)
) {charset};

-- One row per person per role, any number of rows per song. role is writer, publisher, performer or producer.
-- position keeps the order they were entered in. user_id links a writer to a WordPress account.
CREATE TABLE {prefix}songpress_credits (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  song_id bigint(20) unsigned NOT NULL,
  role varchar(16) NOT NULL,
  name varchar(191) NOT NULL DEFAULT '',
  ipi varchar(32) NOT NULL DEFAULT '',
  share decimal(7,4) NULL,
  user_id bigint(20) unsigned NULL,
  position smallint(5) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY song_id (song_id),
  KEY user_id (user_id),
  KEY name (name(100))
) {charset};

-- ISRC, ISWC, CCLI, MLC and other codes: any number per song.
CREATE TABLE {prefix}songpress_identifiers (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  song_id bigint(20) unsigned NOT NULL,
  kind varchar(16) NOT NULL,
  value varchar(64) NOT NULL,
  PRIMARY KEY  (id),
  KEY song_id (song_id),
  KEY kind_value (kind,value)
) {charset};

-- Streaming and other links: any number per song.
CREATE TABLE {prefix}songpress_links (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  song_id bigint(20) unsigned NOT NULL,
  kind varchar(16) NOT NULL,
  url text NOT NULL,
  PRIMARY KEY  (id),
  KEY song_id (song_id)
) {charset};

-- A record of what changed on a song, who changed it and when. Rows are only ever added.
-- A new song gets the lowest family_no no song has. The number of a deleted song is used again, with a new row here (a new id).
CREATE TABLE {prefix}songpress_history (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  song_id bigint(20) unsigned NOT NULL,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  action varchar(24) NOT NULL,
  detail text NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY song_id (song_id)
) {charset};

-- An artist is a band, a solo act or a record label. One site can hold many. Serial numbers are shared across all of them.
-- settings is JSON: default writer and publisher, logo, accent color, default art, links. New settings need no schema change.
CREATE TABLE {prefix}songpress_artists (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(191) NOT NULL,
  slug varchar(100) NOT NULL,
  settings longtext NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY slug (slug)
) {charset};

-- A face for a name: photo, bio and contact details for a person, a band or a publisher.
-- Matched to credits by name (lowercased, spaces collapsed). Photos are Media Library attachments.
CREATE TABLE {prefix}songpress_profiles (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  kind varchar(12) NOT NULL DEFAULT 'person',
  name varchar(190) NOT NULL,
  name_key varchar(190) NOT NULL,
  aliases text,
  photo_id bigint(20) unsigned NOT NULL DEFAULT 0,
  photo_url text,
  bio text,
  email varchar(190) NOT NULL DEFAULT '',
  phone varchar(64) NOT NULL DEFAULT '',
  website text,
  ipi varchar(32) NOT NULL DEFAULT '',
  pro varchar(64) NOT NULL DEFAULT '',
  birthday varchar(10) NOT NULL DEFAULT '',
  address text,
  payee varchar(190) NOT NULL DEFAULT '',
  updated_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY kind_key (kind,name_key)
) {charset};

-- Money. Earnings per song per quarter and source (distrokid, mlc, ascap, ccli), as reported by the
-- statements that were imported. Rows are replaced when money is imported again.
CREATE TABLE {prefix}songpress_earnings (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  song_id bigint(20) unsigned NOT NULL,
  quarter varchar(8) NOT NULL,
  src varchar(12) NOT NULL,
  amount decimal(16,6) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY song_quarter_src (song_id,quarter,src),
  KEY quarter (quarter)
) {charset};

-- What each person earned per song, quarter and source (their share of the statements).
CREATE TABLE {prefix}songpress_person_earnings (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  person varchar(191) NOT NULL,
  person_key varchar(191) NOT NULL,
  work_title varchar(255) NOT NULL DEFAULT '',
  song_id bigint(20) unsigned NOT NULL DEFAULT 0,
  quarter varchar(8) NOT NULL,
  src varchar(12) NOT NULL,
  amount decimal(16,6) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY person_key (person_key),
  KEY quarter (quarter),
  KEY song_id (song_id)
) {charset};

-- Payouts: what was paid to whom for a quarter, and when. Entered by hand, never replaced by an import.
CREATE TABLE {prefix}songpress_payments (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  pay_year smallint(5) unsigned NOT NULL,
  pay_quarter tinyint(3) unsigned NOT NULL,
  kind varchar(12) NOT NULL DEFAULT 'writer',
  party varchar(191) NOT NULL,
  party_key varchar(191) NOT NULL,
  amount decimal(14,2) NOT NULL DEFAULT 0,
  paid tinyint(1) NOT NULL DEFAULT 0,
  paid_on date NULL,
  notes text NULL,
  updated_at datetime NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY pay_key (pay_year,pay_quarter,kind,party_key)
) {charset};

-- Everything from an old SQL or SQLite file, row by row as JSON, so nothing is lost even where SongPress has no screen for it yet.
CREATE TABLE {prefix}songpress_legacy_rows (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  source_table varchar(64) NOT NULL,
  row_key char(32) NOT NULL,
  row_data longtext NOT NULL,
  imported_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY source_row (source_table,row_key)
) {charset};

-- Streams per day and service (estimates), and streams and income per month, store and title.
CREATE TABLE {prefix}songpress_streams (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  day date NOT NULL,
  service varchar(48) NOT NULL,
  streams int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY day_service (day,service)
) {charset};

-- Every statement line ever loaded, whole (row_data = all its columns), so money can be rebuilt without the files.
CREATE TABLE {prefix}songpress_statement_lines (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  src varchar(20) NOT NULL,
  quarter char(7) NOT NULL,
  month char(7) NOT NULL DEFAULT '',
  file_name varchar(190) NOT NULL DEFAULT '',
  line_no int(10) unsigned NOT NULL DEFAULT 0,
  title varchar(255) NOT NULL DEFAULT '',
  isrc varchar(24) NOT NULL DEFAULT '',
  iswc varchar(24) NOT NULL DEFAULT '',
  code varchar(40) NOT NULL DEFAULT '',
  store varchar(64) NOT NULL DEFAULT '',
  units bigint(20) NOT NULL DEFAULT 0,
  amount decimal(18,8) NOT NULL DEFAULT 0,
  song_id bigint(20) unsigned NOT NULL DEFAULT 0,
  row_data longtext NOT NULL,
  loaded_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY src_quarter (src,quarter),
  KEY isrc (isrc),
  KEY code (code),
  KEY song_id (song_id)
) {charset};

CREATE TABLE {prefix}songpress_stats (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  row_key char(32) NOT NULL,
  month char(7) NOT NULL,
  store varchar(64) NOT NULL DEFAULT '',
  title varchar(255) NOT NULL DEFAULT '',
  isrc varchar(24) NOT NULL DEFAULT '',
  song_id bigint(20) unsigned NOT NULL DEFAULT 0,
  units bigint(20) NOT NULL DEFAULT 0,
  earnings decimal(16,6) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY row_key (row_key),
  KEY month (month),
  KEY song_id (song_id)
) {charset};

CREATE TABLE {prefix}songpress_expenses (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  spent_on date NOT NULL,
  payee varchar(191) NOT NULL DEFAULT '',
  category varchar(64) NOT NULL DEFAULT '',
  amount decimal(12,2) NOT NULL DEFAULT 0,
  song_id bigint(20) unsigned NOT NULL DEFAULT 0,
  person varchar(191) NOT NULL DEFAULT '',
  notes text NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY spent_on (spent_on)
) {charset};

-- Work journal: dated notes about the work, optionally tied to a song. Entered by hand; the old journal can be loaded once.
CREATE TABLE {prefix}songpress_journal (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  log_date date NOT NULL,
  kind varchar(16) NOT NULL DEFAULT 'day',
  title varchar(255) NOT NULL DEFAULT '',
  notes longtext NULL,
  place varchar(191) NOT NULL DEFAULT '',
  song_id bigint(20) unsigned NOT NULL DEFAULT 0,
  pinned tinyint(1) NOT NULL DEFAULT 0,
  archived tinyint(1) NOT NULL DEFAULT 0,
  song_key varchar(16) NOT NULL DEFAULT '',
  tempo varchar(16) NOT NULL DEFAULT '',
  authors varchar(255) NOT NULL DEFAULT '',
  latitude varchar(24) NOT NULL DEFAULT '',
  longitude varchar(24) NOT NULL DEFAULT '',
  source_key varchar(64) NULL,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY source_key (source_key),
  KEY log_date (log_date),
  KEY song_id (song_id)
) {charset};

-- Star ratings for songs (1 to 5), one per voter.
CREATE TABLE {prefix}songpress_ratings (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  song_id bigint(20) unsigned NOT NULL,
  voter varchar(64) NOT NULL,
  stars tinyint(3) unsigned NOT NULL,
  created_at datetime NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY song_voter (song_id,voter)
) {charset};

-- Usage log: what people do in the phone app (plays, ratings, favorites, playlists, the tutorial). Shown at the bottom of Stats.
CREATE TABLE {prefix}songpress_usage (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_at datetime NOT NULL,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  kind varchar(24) NOT NULL,
  song_id bigint(20) unsigned NOT NULL DEFAULT 0,
  detail varchar(60) NOT NULL DEFAULT '',
  device varchar(8) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  KEY kind_time (kind,created_at),
  KEY song_id (song_id)
) {charset};

-- Favorites: one row per person and song.
CREATE TABLE {prefix}songpress_favorites (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL,
  song_id bigint(20) unsigned NOT NULL,
  created_at datetime NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY user_song (user_id,song_id),
  KEY song_id (song_id)
) {charset};

-- Radio: playlists. A playlist belongs to one person; shared ones can be played by everyone who can see the works in them.
CREATE TABLE {prefix}songpress_playlists (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL,
  name varchar(120) NOT NULL,
  shared tinyint(1) NOT NULL DEFAULT 0,
  share_token varchar(32) NOT NULL DEFAULT '',
  src_token varchar(32) NOT NULL DEFAULT '',
  created_at datetime NULL,
  PRIMARY KEY  (id),
  KEY user_id (user_id)
) {charset};

CREATE TABLE {prefix}songpress_playlist_songs (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  playlist_id bigint(20) unsigned NOT NULL,
  song_id bigint(20) unsigned NOT NULL,
  position int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY pl_song (playlist_id,song_id),
  KEY song_id (song_id)
) {charset};

-- Art studio: layered cover-art projects. Layers are kept as one JSON list (images, text, shapes, a canvas colour).
CREATE TABLE {prefix}songpress_art (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  song_id bigint(20) unsigned NOT NULL DEFAULT 0,
  name varchar(191) NOT NULL DEFAULT '',
  layers longtext NULL,
  preview_id bigint(20) unsigned NOT NULL DEFAULT 0,
  preview_url varchar(500) NOT NULL DEFAULT '',
  source_key varchar(64) NULL,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY source_key (source_key),
  KEY song_id (song_id)
) {charset};

-- Agreements: a cowriter split confirmation or a publishing agreement for one song, with a signing link per signer.
-- Nobody is emailed: a Manager copies each link and sends it themselves.
CREATE TABLE {prefix}songpress_agreements (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  song_id bigint(20) unsigned NOT NULL DEFAULT 0,
  serial varchar(16) NOT NULL DEFAULT '',
  kind varchar(12) NOT NULL DEFAULT 'split',
  title varchar(255) NOT NULL DEFAULT '',
  body longtext NULL,
  print_token varchar(40) NOT NULL,
  source_key varchar(64) NULL,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY print_token (print_token),
  UNIQUE KEY source_key (source_key),
  KEY song_id (song_id)
) {charset};

CREATE TABLE {prefix}songpress_signers (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  agreement_id bigint(20) unsigned NOT NULL,
  name varchar(191) NOT NULL DEFAULT '',
  role varchar(16) NOT NULL DEFAULT 'writer',
  share varchar(32) NOT NULL DEFAULT '',
  token varchar(40) NOT NULL,
  signed_as varchar(191) NULL,
  signed_at datetime NULL,
  ip varchar(64) NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY token (token),
  KEY agreement_id (agreement_id)
) {charset};

-- Registrations: where each work stands at each registry (MLC, ASCAP, BMI, CCLI, ISWC). A registry is "registered" when the song
-- has its code; otherwise it is "in progress" when marked here (with the date it was started), or "not filed". One row per work family.
CREATE TABLE {prefix}songpress_registrations (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  family_id bigint(20) unsigned NOT NULL,
  society varchar(12) NOT NULL,
  in_progress tinyint(1) NOT NULL DEFAULT 0,
  started_on date NULL,
  reference varchar(191) NOT NULL DEFAULT '',
  note text NULL,
  updated_at datetime NOT NULL,
  updated_by bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY family_society (family_id,society)
) {charset};

-- Filings that belong to one recording, not the whole work: where each ISRC stands at SoundExchange (society 'soundexch'). Kept under
-- the ISRC, letters and digits only, so the status follows the number to whichever version holds it. No row means not filed.
CREATE TABLE {prefix}songpress_recording_filings (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  isrc varchar(24) NOT NULL,
  society varchar(12) NOT NULL,
  state varchar(12) NOT NULL DEFAULT '',
  started_on date NULL,
  filed_on date NULL,
  reference varchar(191) NOT NULL DEFAULT '',
  note text NULL,
  updated_at datetime NOT NULL,
  updated_by bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY isrc_society (isrc,society)
) {charset};

-- Writing sessions: a dated get-together on a song (or an idea), with the people in it, notes, lyrics, an audio link and a chat.
CREATE TABLE {prefix}songpress_sessions (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  session_date date NOT NULL,
  session_time varchar(8) NOT NULL DEFAULT '',
  title varchar(255) NOT NULL DEFAULT '',
  song_id bigint(20) unsigned NOT NULL DEFAULT 0,
  location varchar(190) NOT NULL DEFAULT '',
  notes longtext,
  lyrics longtext,
  audio_url text,
  owner_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  source_key varchar(32) NOT NULL DEFAULT '',
  share_token varchar(40) NOT NULL DEFAULT '',
  lyrics_rev int(10) unsigned NOT NULL DEFAULT 0,
  lyrics_who longtext,
  tempo smallint(5) unsigned NOT NULL DEFAULT 120,
  meter varchar(5) NOT NULL DEFAULT '4/4',
  musical_key varchar(12) NOT NULL DEFAULT '',
  drums varchar(600) NOT NULL DEFAULT '',
  markers text,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  archived_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY session_date (session_date),
  KEY archived_at (archived_at),
  KEY song_id (song_id),
  KEY source_key (source_key),
  KEY share_token (share_token)
) {charset};

CREATE TABLE {prefix}songpress_session_people (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  session_id bigint(20) unsigned NOT NULL,
  name varchar(191) NOT NULL,
  person_key varchar(191) NOT NULL,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  ipi varchar(32) NOT NULL DEFAULT '',
  share varchar(16) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  KEY session_id (session_id),
  KEY person_key (person_key)
) {charset};

CREATE TABLE {prefix}songpress_session_chat (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  session_id bigint(20) unsigned NOT NULL,
  author varchar(191) NOT NULL DEFAULT '',
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  kind varchar(12) NOT NULL DEFAULT 'text',
  body text,
  audio_url text,
  source_key varchar(32) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY session_id (session_id)
) {charset};

-- Who has a live session open right now. One row per person per session, refreshed about every second while
-- the page is open; seen is a Unix time. Nothing else depends on it, so it is left out of backups.
CREATE TABLE {prefix}songpress_session_here (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  session_id bigint(20) unsigned NOT NULL,
  user_id bigint(20) unsigned NOT NULL,
  name varchar(191) NOT NULL DEFAULT '',
  doing varchar(16) NOT NULL DEFAULT '',
  seen int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY session_user (session_id,user_id)
) {charset};

-- Takes recorded in a live session. The sound is an MP3 in the Media Library (attachment_id); lag_ms is the
-- headphone and interface delay that was taken off the start so the take lines up with the click. Each take is a
-- track: it starts offset_ms into the session's timeline, trim_in_ms/trim_out_ms are cut from its two ends, gain is
-- a percentage, rate is the MP3's sample rate. is_mix marks a bounce of the other tracks. rev counts the changes
-- people made to the region (rev_by: who made the last), so a change made offline can tell it is out of date.
CREATE TABLE {prefix}songpress_session_takes (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  session_id bigint(20) unsigned NOT NULL,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  author varchar(191) NOT NULL DEFAULT '',
  name varchar(191) NOT NULL DEFAULT '',
  attachment_id bigint(20) unsigned NOT NULL DEFAULT 0,
  url varchar(500) NOT NULL DEFAULT '',
  duration_ms int(10) unsigned NOT NULL DEFAULT 0,
  lag_ms int(10) unsigned NOT NULL DEFAULT 0,
  bpm smallint(5) unsigned NOT NULL DEFAULT 0,
  rate int(10) unsigned NOT NULL DEFAULT 0,
  offset_ms int(10) unsigned NOT NULL DEFAULT 0,
  trim_in_ms int(10) unsigned NOT NULL DEFAULT 0,
  trim_out_ms int(10) unsigned NOT NULL DEFAULT 0,
  fade_in_ms int(10) unsigned NOT NULL DEFAULT 0,
  fade_out_ms int(10) unsigned NOT NULL DEFAULT 0,
  loop_ms int(10) unsigned NOT NULL DEFAULT 0,
  comp_of bigint(20) unsigned NOT NULL DEFAULT 0,
  gain smallint(5) unsigned NOT NULL DEFAULT 100,
  muted tinyint(1) unsigned NOT NULL DEFAULT 0,
  is_mix tinyint(1) unsigned NOT NULL DEFAULT 0,
  track_id bigint(20) unsigned NOT NULL DEFAULT 0,
  binned tinyint(1) unsigned NOT NULL DEFAULT 0,
  rev int(10) unsigned NOT NULL DEFAULT 0,
  rev_by bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY session_id (session_id),
  KEY track_id (track_id)
) {charset};

-- The tracks of a session's multitrack, top to bottom by position. Each take above is a region on one track
-- (track_id); a region split in two is two rows sharing one file. pan runs -100 (left) to 100 (right). rev and
-- rev_by as on takes.
CREATE TABLE {prefix}songpress_session_tracks (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  session_id bigint(20) unsigned NOT NULL,
  name varchar(191) NOT NULL DEFAULT '',
  color varchar(9) NOT NULL DEFAULT '',
  icon varchar(40) NOT NULL DEFAULT '',
  song_id bigint(20) unsigned NOT NULL DEFAULT 0,
  gain smallint(5) unsigned NOT NULL DEFAULT 100,
  pan smallint(6) NOT NULL DEFAULT 0,
  muted tinyint(1) unsigned NOT NULL DEFAULT 0,
  position int(10) NOT NULL DEFAULT 0,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  rev int(10) unsigned NOT NULL DEFAULT 0,
  rev_by bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY session_id (session_id)
) {charset};

-- What was done on which song on which day (wrote, worked on, released). Feeds the Days view in Notes.
CREATE TABLE {prefix}songpress_activity (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  day date NOT NULL,
  kind varchar(12) NOT NULL DEFAULT 'worked',
  song_id bigint(20) unsigned NOT NULL DEFAULT 0,
  serial varchar(16) NOT NULL DEFAULT '',
  title varchar(255) NOT NULL DEFAULT '',
  detail text,
  source_key varchar(32) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY day (day),
  KEY song_id (song_id),
  KEY source_key (source_key)
) {charset};


-- Who did what, when, anywhere in the app. Managers read it on the Activity log screen. Never edited or deleted by the plugin.
CREATE TABLE {prefix}songpress_audit (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  area varchar(16) NOT NULL DEFAULT '',
  action varchar(48) NOT NULL DEFAULT '',
  subject varchar(255) NOT NULL DEFAULT '',
  detail text,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY area (area),
  KEY user_id (user_id),
  KEY created_at (created_at)
) {charset};

-- Earlier saved copies of a note, so a note can be put back.
CREATE TABLE {prefix}songpress_note_versions (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  entry_id bigint(20) unsigned NOT NULL,
  title varchar(255) NOT NULL DEFAULT '',
  notes longtext NULL,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  saved_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY entry_id (entry_id)
) {charset};

-- Pitch log: where a song was sent (a playlist curator, a radio station, a sync library), when to follow up, and how it went.
CREATE TABLE {prefix}songpress_pitches (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  song_id bigint(20) unsigned NOT NULL DEFAULT 0,
  channel varchar(64) NOT NULL DEFAULT '',
  sent_to varchar(191) NOT NULL DEFAULT '',
  sent_at varchar(10) NOT NULL DEFAULT '',
  follow_up varchar(10) NOT NULL DEFAULT '',
  outcome varchar(16) NOT NULL DEFAULT 'open',
  notes text,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY song_id (song_id),
  KEY outcome (outcome),
  KEY follow_up (follow_up)
) {charset};

-- Pitch kit: the files, bio and rights notes a work needs to be pitched. Files are links to the Media Library or anywhere on the web.
CREATE TABLE {prefix}songpress_pitch_kits (
  song_id bigint(20) unsigned NOT NULL,
  wav_url text,
  clean_url text,
  instr_url text,
  stems_url text,
  photo_url text,
  bio text,
  bio_url text,
  mood varchar(191) NOT NULL DEFAULT '',
  contact varchar(191) NOT NULL DEFAULT '',
  explicit tinyint(1) NOT NULL DEFAULT 0,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (song_id)
) {charset};

CREATE TABLE {prefix}songpress_lyric_versions (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  family_id bigint(20) unsigned NOT NULL,
  field varchar(16) NOT NULL DEFAULT 'lyrics',
  body longtext NULL,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  saved_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY family_field (family_id,field)
) {charset};
