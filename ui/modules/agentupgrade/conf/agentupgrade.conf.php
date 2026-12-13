<?php
/*
 * 에이전트 업그레이드 설정. 값만 고치면 된다.
 *
 * 처음 쓸 때 꼭 채울 것: patch_dir, patch_url
 */
return [
	// ── 패치 파일 ───────────────────────────────────────────────────────────

	// 패치 파일을 둔 웹 서버 폴더. 화면이 이 폴더를 읽어 파일 목록을 보여 준다.
	// 예: '/usr/share/zabbix/agentpatch'
	'patch_dir' => '',

	// 위 폴더를 대상 서버에서 여는 주소. 대상 서버가 이 주소에서 파일을 내려받는다.
	// 예: 'http://10.1.1.10/zabbix/agentpatch'   (로그인 없이 열려야 한다)
	'patch_url' => '',

	// 화면에서 올릴 수 있는 파일의 최대 크기 (MB). 0 이면 올리기 기능을 끈다.
	// patch_dir 에 웹 서버(PHP) 계정의 쓰기 권한이 있어야 한다. 나눠서 보내므로 php.ini 의 업로드 제한은 안 바꿔도 된다.
	'upload_max_mb' => 200,

	// 키 => 파일. 두 가지로 쓴다.
	//   1) 그 OS(또는 묶음)의 기본 선택 파일
	//   2) patch_dir 를 읽을 수 없을 때(권한 없음 등)의 파일 목록
	// 키: 'linux' / 'aix' / 'windows', 묶음 이름('RHEL 7'), 설치 방식까지 나눈 이름('RHEL 7 · 패키지', 'RHEL 7 · 압축').
	//     자세한 이름이 먼저다.
	// 값: 파일 이름이나 경로(파일 이름만 쓴다. 주소는 patch_url + 파일 이름) 또는 http 로 시작하는 전체 주소.
	'files' => [
		// 'RHEL 7' => '/usr/share/zabbix/agentpatch/zabbix-agent-7.0.26-release1.el7.x86_64.rpm',
		// 'RHEL 8' => '/usr/share/zabbix/agentpatch/zabbix-agent-7.0.26-release1.el8.x86_64.rpm',
		// 'aix' => '/usr/share/zabbix/agentpatch/zabbix_agent-7.0.26-aix-7.1-powerpc.tar.gz',
		// 'windows' => '/usr/share/zabbix/agentpatch/zabbix_agent-7.0.26-windows-amd64-openssl.msi'
	],

	// 목표 버전. 파일 이름에 버전(7.0.26)이 들어 있으면 그 버전을 쓴다.
	'target_version' => '7.0.26',

	// ── 설치 스크립트 (OS => 파일 확장자 => scripts 폴더의 파일) ───────────────
	// 비어 있으면 실행하지 않고 "설치 스크립트 없음" 으로 표시한다. 새 방식이 필요하면 scripts 폴더에 파일을 만들고 여기에 적는다.
	// 종료 코드가 0 이 아니면 실패로 본다. 쓸 수 있는 변수:
	//   $FILE 내려받은 파일   $DIR 작업 폴더   $BIN 지금 떠 있는 에이전트 실행 파일   $CONF 그 설정 파일   $VERSION 목표 버전
	'install' => [
		'linux' => [
			'rpm' => 'install_rpm.sh',
			'tar.gz' => 'install_targz.sh',
			'tgz' => 'install_targz.sh',
			'tar' => 'install_targz.sh'
		],
		// AIX 와 윈도우는 흉내 낸 환경에서만 시험했다. 실제 서버 한 대로 먼저 확인한다.
		'aix' => [
			'tar.gz' => 'install_targz.sh',
			'tgz' => 'install_targz.sh',
			'tar.z' => 'install_targz.sh',
			'tar' => 'install_targz.sh',
			'rpm' => 'install_rpm.sh',
			'bff' => 'install_bff.sh'
		],
		'windows' => [
			'msi' => 'install_msi.ps1',
			'zip' => 'install_zip.ps1'
		]
	],

	// 패키지 파일 확장자. 패키지로 설치한 서버에는 패키지 파일만, 압축으로 설치한 서버에는 그 밖의 파일만 쓸 수 있다.
	// (섞으면 에이전트가 두 개 깔린다)
	'package_extensions' => ['rpm', 'deb', 'bff', 'msi'],

	// 재기동 스크립트 (scripts 폴더의 파일). 비우면 자동: 서비스(systemd, init, AIX SRC, 윈도우 서비스)면 서비스 재시작,
	// 아니면 종료 후 같은 설정으로 다시 실행.
	'restart' => ['linux' => '', 'aix' => '', 'windows' => ''],

	// ── 대상 서버의 작업 폴더 ───────────────────────────────────────────────
	// 관리자만 쓸 수 있는 곳이어야 한다 (/tmp 는 다른 사용자가 파일을 바꿔치기할 수 있어 쓰지 않는다). 빈칸 없는 경로.
	// 에이전트가 root 가 아니면 이 값 대신 에이전트 설치 폴더 안의 .zbx_agent_upgrade 를 쓴다.
	'work_dir' => [
		'linux' => '/var/lib/zbx_agent_upgrade',
		'aix' => '/var/adm/zbx_agent_upgrade',
		'windows' => 'C:\\Windows\\zbx_agent_upgrade'
	],

	// 조사할 때 sudo 가 되는지도 본다 (sudo -n true). 패치에는 쓰지 않고 표시만 한다.
	// 권한이 없는 서버에는 sudo 거부 기록이 보안 로그에 남을 수 있다. 싫으면 false.
	'check_sudo' => true,

	// ── OS 확인 ─────────────────────────────────────────────────────────────
	// 위에서부터 값이 있는 첫 아이템을 쓴다. os 가 null 이면 값의 첫 글자(Linux / AIX / Windows)로 정한다.
	'os_items' => [
		['key' => 'system.run[/zabbix/script/OS_VERSION_LINUX.sh,]', 'os' => 'linux'],
		['key' => 'system.run[/zabbix/script/OS_VER.sh]', 'os' => 'aix'],
		['key' => 'system.uname', 'os' => null]
	],

	// OS 버전 글자 => 묶음 이름. 위에서부터 처음 맞는 것. 없으면 "linux (기타)" 처럼 묶는다.
	'groups' => [
		'linux' => [
			'/(red\s*hat|rhel|centos|rocky|alma|oracle)\D*6(\.|\D|$)|\.el6/i' => 'RHEL 6',
			'/(red\s*hat|rhel|centos|rocky|alma|oracle)\D*7(\.|\D|$)|\.el7/i' => 'RHEL 7',
			'/(red\s*hat|rhel|centos|rocky|alma|oracle)\D*8(\.|\D|$)|\.el8/i' => 'RHEL 8',
			'/(red\s*hat|rhel|centos|rocky|alma|oracle)\D*9(\.|\D|$)|\.el9/i' => 'RHEL 9'
		],
		'aix' => [
			'/(^|\D)7[.]?1/' => 'AIX 7.1',
			'/(^|\D)7[.]?2/' => 'AIX 7.2',
			'/(^|\D)7[.]?3/' => 'AIX 7.3',
			'/(^|\D)6[.]?1/' => 'AIX 6.1'
		],
		'windows' => [
			'/Server 2008/i' => 'Windows 2008',
			'/Server 2012/i' => 'Windows 2012',
			'/Server 2016/i' => 'Windows 2016',
			'/Server 2019/i' => 'Windows 2019',
			'/Server 2022/i' => 'Windows 2022',
			'/Server 2025/i' => 'Windows 2025'
		]
	],

	// 파일 이름 => OS. 다른 OS 파일을 고르는 실수를 막는다. 위에서부터 처음 맞는 것. 없으면 검사하지 않는다.
	'file_os' => [
		'/aix|\.bff$/i' => 'aix',
		'/windows|\.msi$|\.exe$/i' => 'windows',
		'/linux|\.rpm$|\.deb$|\.el\d/i' => 'linux'
	],

	// ── 실행 ────────────────────────────────────────────────────────────────
	// 웹 서버에서 동시에 일하는 작업자 수. 화면을 닫아도 계속 돈다.
	// Zabbix 서버의 StartTrappers(기본 5)보다 작게 둔다. 서버가 많아 조사가 느리면 둘 다 늘린다.
	'workers' => 3,

	// 묶음마다 처음에는 조금만 하고, 성공한 수가 쌓이면 늘린다: [성공 수 => 동시에 패치할 수].
	// 아래는 1대 성공 전에는 1대씩, 10대 성공 전에는 10대까지, 그 뒤에는 max_pending 까지.
	'ramp' => [1 => 1, 10 => 10],
	'max_pending' => 50,			// 동시에 패치 중인 서버의 최대 수 (전체)
	'stop_after_fail' => 2,			// 묶음에서 패치를 시작한 서버가 연속으로 이 수만큼 실패하면 그 묶음의 남은 서버를 자동 중지

	'poll_interval' => 10,			// 결과 확인 간격 (초)
	'verify_timeout' => 300,		// 패치 시작 후 이 시간(초) 안에 목표 버전으로 응답하지 않으면 실패
	'download_timeout' => 180,		// 대상 서버의 내려받기 제한 시간 (초)
	'command_timeout' => 20,		// 원격 명령 제한 시간 (초). 5.x 에이전트는 자기 설정의 Timeout(기본 3초)이 먼저 걸린다

	// ── 로그 ────────────────────────────────────────────────────────────────
	// 웹 서버의 로그 파일. 서버별로 어느 단계에서 무엇이 왜 실패했는지 남는다. 빈칸이면 쓰지 않는다.
	// 폴더를 미리 만들고 웹 서버(PHP) 계정에 쓰기 권한을 준다. 웹으로 열리는 폴더 안에 두지 않는다.
	'log_file' => '/var/log/zabbix_agentupgrade/agentupgrade.log',
	'log_max_mb' => 20,				// 이 크기를 넘으면 .1 로 옮기고 새로 쓴다 (한 개만 보관)

	// ── 저장 ────────────────────────────────────────────────────────────────
	// 전용 표 이름. 없으면 화면을 열 때 만든다. 만들 권한이 없으면 sql/ 의 파일을 실행한다.
	'table' => 'agent_upgrade'
];
