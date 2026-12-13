<?php
// 시험 환경 전용 (compose.yaml 이 모듈의 conf 위에 덮어 연결한다). 진짜 설정에서 다른 값만 적는다. 운영에는 쓰지 않는다.
return array_replace(require '/conf-real/agentupgrade.conf.php', [
	'patch_dir' => '/usr/share/zabbix/agentpatch',
	'patch_url' => 'http://web:8080/agentpatch',
	'log_file' => '/tmp/agentupgrade.log',
	'poll_interval' => 3,
	'verify_timeout' => 60
]);
