-- 에이전트 업그레이드 모듈의 전용 표. 코어 표는 바꾸지 않고, 코어 표로의 외래 키도 걸지 않는다.
-- 화면을 처음 열 때 자동으로 만든다. Zabbix DB 계정에 CREATE 권한이 없을 때만 직접 실행한다.
-- 지우기: DROP TABLE agent_upgrade;
CREATE TABLE IF NOT EXISTS agent_upgrade (
	id bigserial PRIMARY KEY,
	kind varchar(16) NOT NULL DEFAULT '',
	batch integer NOT NULL DEFAULT 0,
	lane varchar(255) NOT NULL DEFAULT '',
	hostid bigint NOT NULL,
	host varchar(128) NOT NULL DEFAULT '',
	name varchar(128) NOT NULL DEFAULT '',
	os varchar(16) NOT NULL DEFAULT '',
	os_version varchar(255) NOT NULL DEFAULT '',
	os_group varchar(64) NOT NULL DEFAULT '',
	install_type varchar(16) NOT NULL DEFAULT '',
	route varchar(16) NOT NULL DEFAULT '',
	work_dir varchar(255) NOT NULL DEFAULT '',
	file varchar(255) NOT NULL DEFAULT '',
	dest_dir varchar(255) NOT NULL DEFAULT '',
	script_ref varchar(64) NOT NULL DEFAULT '',
	restart_by varchar(16) NOT NULL DEFAULT '',
	version_from varchar(32) NOT NULL DEFAULT '',
	version_to varchar(32) NOT NULL DEFAULT '',
	version_now varchar(32) NOT NULL DEFAULT '',
	status varchar(16) NOT NULL DEFAULT '',
	step integer NOT NULL DEFAULT 0,
	launched integer NOT NULL DEFAULT 0,
	fail_type varchar(64) NOT NULL DEFAULT '',
	reason varchar(2048) NOT NULL DEFAULT '',
	output text NOT NULL,
	script_name varchar(255) NOT NULL DEFAULT '',
	script text NOT NULL,
	userid bigint NOT NULL DEFAULT 0,
	username varchar(255) NOT NULL DEFAULT '',
	clock integer NOT NULL DEFAULT 0,
	updated integer NOT NULL DEFAULT 0
);
CREATE INDEX IF NOT EXISTS agent_upgrade_1 ON agent_upgrade (hostid, id);
CREATE INDEX IF NOT EXISTS agent_upgrade_2 ON agent_upgrade (status, updated);
CREATE INDEX IF NOT EXISTS agent_upgrade_3 ON agent_upgrade (batch, lane);
