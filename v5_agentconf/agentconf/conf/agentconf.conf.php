<?php
/**
 * 에이전트 설정 일괄 변경 화면 설정. 값만 고치면 된다 (코드 수정 불필요).
 */
return [
	// 결과/로그와 올린 엑셀을 저장할 폴더. 웹 서버(php-fpm/apache) 계정이 쓸 수 있어야 한다.
	// 비워 두면 이 모듈 폴더 안의 data/ 를 쓴다.
	'data_dir' => '',

	// 화면 "새 서버 IP (판정 기준)" 칸의 기본값. 확인 스크립트 출력의 Server= / ServerActive= 줄에
	// 화면에 입력한 IP 가 모두 들어 있으면 "O", 아니면 "X". 적용 스크립트가 추가하는 IP 와 같아야 한다.
	'new_ip' => '10.221.29.103',

	// 엑셀 머리글 이름. 이 글자가 있는 칸을 찾아 그 열을 쓴다. 못 찾으면 뒤의 열 글자를 쓴다.
	'excel' => [
		'name_header' => '이름',      'name_col' => 'A',
		'iface_header' => '인터페이스', 'iface_col' => 'H',
		'status_header' => '상태',     'status_col' => 'J',
		'result_header' => '변경여부', 'result_col' => 'O'
	],

	// 시트 이름 → OS 구분. 시트 이름에 이 글자가 들어 있으면 그 OS 로 본다 (대소문자 무시).
	'sheet_os' => [
		'linux' => 'linux',
		'aix' => 'aix',
		'windows' => 'windows'
	],

	// OS 별 기본 스크립트 ID (화면에서 바꿀 수 있다). 0 = 선택 안 함.
	//   apply   : 설정 변경(적용) 스크립트
	//   check   : 확인 스크립트. 0 이면 적용 스크립트 출력으로 판정한다.
	//   restart : 재기동 스크립트. 설정 변경이 O 인 호스트만 실행. 0 = 재기동 안 함.
	//             재기동 후 응답 확인은 확인 스크립트로 한다 (확인이 0 이면 Zabbix 의 agent.ping 값으로 본다).
	// 사진 기준: 27 리눅스 설정 백업 및 변경, 28 리눅스 재시작, 31 윈도우 config 수정, 32 윈도우 재시작, 33 리눅스 config 확인
	'scripts' => [
		'linux' => ['apply' => 27, 'check' => 33, 'restart' => 0],
		'aix' => ['apply' => 0, 'check' => 0, 'restart' => 0],
		'windows' => ['apply' => 31, 'check' => 0, 'restart' => 0]
	],

	// 동시에 실행할 호스트 수 기본값 (화면에서 1~10).
	// 원격 스크립트는 Zabbix 서버의 trapper 프로세스가 처리한다 (StartTrappers, 기본 5).
	// trapper 는 에이전트 active 데이터도 받으므로 StartTrappers 보다 작게 (기본 5 이면 3 이하) 둔다.
	'concurrency' => 3,

	// 재기동과 재기동 후 응답 확인.
	// 28번(리눅스)은 systemd-run 으로 20초 뒤, 32번(윈도우)은 예약 작업으로 10초 뒤 재시작한다.
	// 그래서 재기동 스크립트가 "성공"해도 아직 재시작 전이다. delay 초 뒤부터 확인 스크립트로 에이전트가 다시 응답하는지 본다.
	// delay 가 재시작 지연보다 짧으면 재시작 전의 에이전트가 응답해 잘못 "O" 가 나오므로 넉넉히 둔다.
	'restart' => [
		'delay' => ['linux' => 45, 'aix' => 45, 'windows' => 30],  // 재기동 요청 후 첫 응답 확인까지 (초)
		'verify_retry' => 4,       // 응답 확인 시도 횟수. 모두 실패하면 재기동 X (에이전트가 내려갔을 수 있음)
		'verify_interval' => 20,   // 응답 확인 재시도 간격 (초)
		'max_pending' => 5,        // 응답 확인 전인 재기동은 동시에 이 수까지만 (에이전트가 한꺼번에 내려가는 것 방지)
		'stop_after_fail' => 2,    // 재기동 실패가 연속 이 수만큼 나면 남은 재기동을 자동 중지
		// 재기동 스크립트 "출력"에 이 글자가 있으면 실패로 본다. (원격 명령은 명령이 실패해도 출력만 돌려준다)
		'fail_patterns' => [
			'/Failed to/i', '/Interactive authentication required/i', '/Access denied/i', '/Access is denied/i',
			'/Permission denied/i', '/command not found/i', '/No such file or directory/i', '/not recognized/i',
			'/cannot find/i', '/ERROR:/i', '/액세스가 거부/u', '/오류:/u', '/찾을 수 없/u'
		]
	],

	// 하단 조회 화면 한 번에 읽을 최대 결과 줄 수.
	'search_limit' => 20000
];
