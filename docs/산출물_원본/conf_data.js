// 설정 파일 변수별 설명 (build.js 가 읽는다)
// 열: 변수 | 형식 | 기본값 | 의미 | 값을 바꾸면 / 적는 예
module.exports = [
	{
		file: 'conf/itsm.conf.php',
		used: 'SW 인벤토리(목록 기준), 저사용/고사용 서버 사용현황, 일일점검 Top 10, 윈도우즈 패치 현황(Description 열)',
		reader: '`includes/ItsmRepository.php`',
		desc: 'ITSM 시스템이 관리하는 서버 목록 표의 위치. 모듈은 이 표를 읽기만 한다. 읽는 열: `id`, `ci_name`(서버명), `ip_address`, `description`. Zabbix DB 접속 계정에 이 표의 SELECT 권한이 있어야 한다.',
		vars: [
			['`schema`', '문자열', '설치 시 지정', 'ITSM 표가 들어 있는 DB 스키마 이름', '영문자/숫자/밑줄만. 별도 스키마가 없으면 `public`. 확인: `psql -c "\\dt *.itsm_info"` 의 Schema 열'],
			['`table`', '문자열', '설치 시 지정', 'ITSM 서버 목록 표 이름', '예) `itsm_info`. 비워 두면 ITSM 연동을 하지 않는다(SW 인벤토리 빈 목록 + 안내, Description 은 "-")']
		]
	},
	{
		file: 'conf/swinventory.conf.php',
		used: 'SW 인벤토리 (Agent 미설치/예외 입력과 표시)',
		reader: '`includes/AgentStatusRepository.php`',
		desc: 'Zabbix 에 등록되지 않은 ITSM 서버의 Agent 상태(미설치/예외)와 사유를 저장하는 표의 위치. 표가 없으면 화면을 처음 열 때 자동으로 만든다. 키는 `itsm_` + ITSM id, 같은 키는 가장 최근(`clock` 최대) 기록이 현재 상태다.',
		vars: [
			['`agent_table_schema`', '문자열', '`\'\'` (빈 값)', 'Agent 상태 표의 스키마', '비우면 DB 계정의 기본 스키마(search_path). 영문자/숫자/밑줄만'],
			['`agent_table`', '문자열', '`extends_agent`', 'Agent 상태 표 이름', '열: `hostid`, `agent`(2 미설치, 4 예외), `explanation`, `clock`, `userid`, `username`, `useralias`. 수동 생성 SQL: `sql/extends_agent.sql`']
		]
	},
	{
		file: 'conf/serverusage.conf.php',
		used: '저사용 / 고사용 서버 사용현황, 일일점검 CPU·Memory Top 10',
		reader: '`includes/ServerUsageService.php`, `actions/reports/serverusage/ServerUsageController.php`',
		desc: '사용률로 볼 아이템, 판정 기준, 업무시간, 조회 기간 한도, 집계 결과 저장 시간을 정한다. 집계는 Zabbix 시간별 요약 표(`trends`, `trends_uint`)를 읽는다.',
		vars: [
			['`cpu_item_keys.exact`', '문자열 배열', '`100-system.cpu.util[all,idle,avg1]` (리눅스)\n`system.cpu.util` (윈도우)', 'CPU 사용률(%) 아이템 키. 키가 정확히 같은 아이템을 쓴다', '서버 종류별 CPU 사용률 키를 추가/삭제. 값은 0~100 이어야 한다. 실수/정수 형식 모두 집계'],
			['`cpu_item_keys.prefix`', '문자열 배열', '`system.run[cat /zabbix/script/res_vmstat.log|awk` (유닉스)', 'CPU 사용률 키의 앞부분. 이 글자로 시작하는 키를 쓴다', '키 뒷부분이 서버마다 다르거나 길 때 사용. `|`, `[` 도 일반 글자로 비교'],
			['`memory_item_keys.exact`', '문자열 배열', '`vm.memory.size[pused]` (윈도우)\n`system.run[/zabbix/shells/MEM_COMP.sh]` (유닉스)', '메모리 사용률(%) 아이템 키 (일일점검 Memory Top 10 전용)', '비우면 Memory Top 10 창에 설정 안내 표시'],
			['`memory_item_keys.prefix`', '문자열 배열', '`[]`', '메모리 사용률 키의 앞부분', 'exact 와 같은 규칙'],
			['`thresholds.low_avg`', '정수(%)', '`30`', '저사용: 기간 평균 CPU 가 이 값 이하', '사용자가 [기준설정] 에서 저장한 값이 있으면 그 값이 우선 (프로파일 `web.report.server.cpulow`)'],
			['`thresholds.low_peak`', '정수(%)', '`70`', '저사용: 기간 Peak CPU 가 이 값 이하', '[기준설정] 값 우선 (`web.report.server.peaklow`)'],
			['`thresholds.high_avg`', '정수(%)', '`50`', '고사용: 기간 평균 CPU 가 이 값 이상', '[기준설정] 값 우선'],
			['`thresholds.high_peak`', '정수(%)', '`70`', '고사용: 기간 Peak CPU 가 이 값 이상', '[기준설정] 값 우선. 판정은 평균과 Peak 두 조건을 모두 만족(그리고)'],
			['`business_hours`', '[시작 시, 끝 시]', '`[9, 18]`', '"업무시간" 을 골랐을 때 집계할 시간대. 시작 시 포함, 끝 시 미포함 (09:00~17:59)', '업무외시간은 이 밖의 시간(요일 무관). 사용자 시간대 기준'],
			['`business_days`', 'ISO 요일 배열', '`[1, 2, 3, 4, 5]` (월~금)', '"업무시간" 집계 요일 (월 1 ~ 일 7)', '`[]` 이면 모든 요일. 공휴일은 구분하지 않음'],
			['`business_peak_whole_day`', '참/거짓', '`true`', '"업무시간" 의 Peak 를 업무일 하루 전체(0~24시)의 최대로 볼지', '`false` 면 Peak 도 업무시간 안의 최대로 계산'],
			['`max_period_days`', '정수(일)', '`366`', '한 번에 조회할 수 있는 최대 기간', '넘으면 조회하지 않고 안내'],
			['`cache_seconds`', '정수(초)', '`300`', '같은 조건의 집계 결과를 저장해 두는 시간', '페이지 이동/정렬/내보내기가 빨라짐. 0 이면 매번 계산. 위치: 웹 서버 임시 폴더 `dmove_cache`']
		]
	},
	{
		file: 'conf/dailycheck.conf.php',
		used: '일일점검',
		reader: '`actions/reports/dailycheck/DailyCheckList.php`',
		desc: '점검 항목 7개를 트리거 태그로 구분한다. 항목마다 "이 태그(이름=값)가 달린 트리거" 를 가진 호스트 수(점검대상)와, 점검 구간에 그 트리거가 장애를 낸 호스트 수(장애)를 센다. 태그는 데이터 수집 > 호스트/템플릿 > 트리거 의 태그와 같아야 한다.',
		vars: [
			['`tag_name`', '문자열', '`REPORTS`', '점검 항목 구분 태그의 이름 (7개 항목 공통)', '비우면 모든 항목이 "-" 와 설정 안내'],
			['`tag_values.os`', '문자열', '`OS_REBOOT`', 'OS기동상태 항목의 태그 값', '비우면 그 항목만 "-"'],
			['`tag_values.work`', '문자열', '`PROC_DOWN`', '업무솔루션 프로세스 기동여부', '〃'],
			['`tag_values.disk90`', '문자열', '`DISK_USAGE`', 'Disk Usage 90% 초과', '〃'],
			['`tag_values.disk30`', '문자열', '`FS_DIFF`', 'Disk Usage 전일 대비 30% 급증', '〃'],
			['`tag_values.cpu20`', '문자열', '`CPU_DIFF`', 'CPU Usage(업무시간) 전일 대비 20% 급증', '〃'],
			['`tag_values.paging`', '문자열', '`PAGING_SPACE`', 'Paging space 기준 초과(1%)', '〃'],
			['`tag_values.duplex`', '문자열', '`HA_SOLUTION`', '이중화 솔루션 상태', '〃']
		]
	},
	{
		file: 'conf/winpatch.conf.php',
		used: '윈도우즈 패치 현황, 상세보기 팝업',
		reader: '`includes/WinPatchService.php`',
		desc: '윈도우 서버의 설치 패치 목록 파일을 수집하는 아이템과, 그 파일을 표로 나눌 열 이름을 정한다. 대상 호스트는 인벤토리 OS 에 "windows" 가 들어 있는 호스트다.',
		vars: [
			['`item_key`', '문자열', '`vfs.file.contents[C:\\Program Files\\zabbix\\script\\Result\\Win_Update_All.txt,ANSI]`', '패치 목록 파일을 읽는 아이템 키 (정확히 일치)', '키가 다르면 모든 호스트가 "없음". 비우면 설정 안내. 작은따옴표 안의 `\\` 는 그대로 적음'],
			['`columns`', '문자열 배열', '`Caption`, `CSName`, `Description`, `FixComments`, `HotFixID`, `InstallDate`, `InstalledBy`, `InstalledOn`, `Name`, `ServicePackInEffect`', '상세 표의 열 이름. 파일 제목 줄에서 각 이름의 위치를 찾아 줄을 자른다', '파일 제목 줄과 이름/순서가 같아야 함. 상세 팝업의 표 제목으로도 쓰임']
		]
	},
	{
		file: 'conf/usageexport.conf.php',
		used: 'CPU/Memory 전체 사용률 추출',
		reader: '`includes/UsageExportService.php`',
		desc: '내보낼 아이템과 기간/줄 수 한도, 파일 나누기 단위, 업무시간을 정한다. 값은 Zabbix 이력 표(`history`, `history_uint`)에서 읽는다.',
		vars: [
			['`cpu_item_keys`', '문자열 배열', '`system.cpu.util`\n`100-system.cpu.util[all,idle,avg1]`', '내보낼 CPU 사용률 아이템 키 (정확히 일치)', '비우면 설정 안내. 저사용/고사용 화면의 키와 별도'],
			['`memory_item_keys`', '문자열 배열', '`vm.memory.size[pused]`\n`system.run[/zabbix/script/MEMORY_USAGE.sh]`', '내보낼 메모리 사용률 아이템 키 (정확히 일치)', '〃'],
			['`max_period_days`', '정수(일)', '`93`', '한 번에 내보낼 수 있는 최대 기간 (약 3개월)', '넘으면 내보내지 않고 안내'],
			['`assumed_interval`', '정수(초)', '`180`', '예상 줄 수 계산에 쓰는 기본 수집 간격. 예상 = 아이템마다 기간(초) ÷ 수집 간격', '아이템의 수집 간격을 읽지 못할 때만 이 값을 씀 (화면 안내용)'],
			['`max_rows`', '정수(줄)', '`10000000`', '내보낼 수 있는 최대 값 줄 수. [CSV 내보내기] 때 실제 줄 수(COUNT)로 비교', '넘으면 기간/대상을 줄이라는 안내'],
			['`split_rows`', '정수(줄)', '`1000000`', '파일 하나의 최대 줄 수 (제목 줄 포함)', '넘으면 `_00`, `_01` … 로 나눠 zip 하나로 받음. 제목 줄은 첫 파일에만'],
			['`business_hours`', '[시작 시, 끝 시]', '`[9, 18]`', '"업무시간" 을 고르면 이 시간대 값만 내보냄 (끝 시 미포함)', 'DB 서버 시간대 기준. 요일 무관']
		]
	},
	{
		file: 'conf/perftrend.conf.php',
		used: '성능 데이터 추세 분석 (CSV)',
		reader: '`includes/PerfTrendService.php`',
		desc: 'CSV 내려받기의 크기 한도.',
		vars: [
			['`max_csv_rows`', '정수(줄)', '`1000000`', 'CSV 에 넣을 수 있는 최대 값 줄 수', '넘으면 파일을 만들지 않고 안내 (서버 메모리 보호)']
		]
	},
	{
		file: 'conf/userunconnect.conf.php',
		used: '장기 미접속 계정 현황',
		reader: '`actions/users/userunconnect/UserUnconnectList.php`',
		desc: '장기 미접속 판정 기준. 마지막 접속은 세션 기록(`sessions.lastaccess`), 계정 생성 시각은 감사 로그(`auditlog`)의 "유저 추가" 기록으로 본다. 파일이나 값이 없으면 아래 기본값을 쓴다.',
		vars: [
			['`inactive_days`', '정수(일)', '`60`', '이 일수 동안 접속 기록이 없으면 장기 미접속', '1 미만이면 1 로 처리'],
			['`created_check`', '`exclude_recent` / `required` / `none`', '`exclude_recent`', '새로 만든 계정을 목록에서 빼는 방법', '`exclude_recent`: 최근 N일 안에 만든 기록이 있는 계정만 제외(기록 없는 계정은 표시)\n`required`: N일보다 전에 만든 기록이 있는 계정만 표시\n`none`: 생성일을 보지 않음'],
			['`exclude_userids`', '정수 배열', '`[1]` (Admin)', '항상 목록에서 빼는 유저 ID', '예) `[1, 5, 9]`. `[]` 이면 제외 없음']
		]
	},
	{
		file: 'conf/sidebar.conf.php',
		used: '사이드바 아래쪽 메뉴 (모든 화면)',
		reader: '`Module.php` 의 `addSidebarLinks()`',
		desc: '사이드바 아래쪽 사용자 메뉴에 링크를 넣고, 코어 메뉴 일부를 뺀다.',
		vars: [
			['`links`', '배열 (`label`, `url`, `icon`)', '"Agent 설치파일" `agent/agent.zip` (`ZBX_ICON_SUPPORT`)\n"사용자매뉴얼" `user_manual.zip` (`ZBX_ICON_HELP_CIRCLED`)', '추가할 링크. 위에서부터 "사용자 설정" 위에 놓이고 새 창으로 열림', '`url` 은 웹 폴더(zabbix.php 위치) 기준 상대 주소 또는 `http(s)://` 전체 주소. 파일은 웹 폴더의 그 위치에 둔다. `icon` 비우면 아이콘 없음'],
			['`remove_core`', '문자열 배열', '`Support`, `Integrations`, `Help`', '뺄 코어 메뉴 (영문 라벨)', '`[]` 이면 코어 메뉴 그대로']
		]
	},
	{
		file: 'conf/login.conf.php (견본 login.conf.example.php)',
		used: '로그인 화면 (OTP / MPASS 추가 인증)',
		reader: '`includes/LoginAuth.php`, `includes/LoginAuthView.php`',
		desc: '로그인 추가 인증 설정. 이 파일이 없거나 `enabled` 가 false 면 Zabbix 기본 로그인이다. 인증 서버 주소와 회사 정보가 들어가므로 웹 서버 계정만 읽을 수 있게 둔다(예: `chmod 640`).',
		vars: [
			['`enabled`', '참/거짓', '`false`', 'OTP / MPASS 추가 인증 사용', '`true` 면 로그인 화면에 OTP 칸과 MPASS 선택이 나옴'],
			['`company_code`', '문자열', '설치 시 지정', 'OTP 서버에 보내는 회사 코드 (`CompanyCode`)', ''],
			['`asstsq`', '문자열', '설치 시 지정', 'OTP / MPASS 서버에 보내는 시스템 식별값 (`asstsq`)', ''],
			['`host_ip`', '문자열', '설치 시 지정', '이 Zabbix 웹 서버의 IP (OTP 요청의 `sysIP`)', ''],
			['`otp_url`', 'URL', '설치 시 지정', 'OTP 번호 확인 주소', '응답이 정확히 `0` 이면 성공'],
			['`mpass_auth_url`', 'URL', '설치 시 지정', 'MPASS 간편인증 요청(`type=A`) / 취소(`type=C`) 주소', '요청 응답 `1:<cid>` 이면 접수'],
			['`mpass_conf_url`', 'URL', '설치 시 지정', 'MPASS 승인 결과 확인 주소', '응답 `S` 이면 승인'],
			['`ssl_verify`', '참/거짓', '`true`', '인증 서버 HTTPS 인증서 확인', '`false` 면 인증서를 확인하지 않음(`ca_file` 무시). 사내 인증서라 확인에 실패하면 `ca_file` 지정 또는 `false`'],
			['`ca_file`', '파일 경로', '`\'\'`', '인증서 확인에 쓸 CA 인증서(PEM) 파일', '`ssl_verify=true` 일 때만 사용'],
			['`connect_timeout`', '정수(초)', '`5`', '인증 서버 연결 제한 시간', '넘으면 인증 실패(로그인 차단)'],
			['`timeout`', '정수(초)', '`10`', '인증 서버 응답 제한 시간', '〃'],
			['`mpass_wait`', '정수(초)', '`30`', 'MPASS 휴대폰 승인 대기 시간. 화면은 5초마다 결과 확인', '지나면 요청 취소(`type=C`) 후 로그인 화면으로'],
			['`log_path`', '폴더 경로', '`/var/log/zabbix/log`', '인증 로그 폴더. 파일명 `OTP_YYYY-MM-DD.log`', '아이디, IP, 서버 응답을 기록 (OTP 번호는 기록하지 않음). 웹 서버 계정 쓰기 권한 필요'],
			['`logo`', '경로', '`\'\'`', '로그인 화면 Zabbix 로고 아래에 붙일 그림', '예) `modules/dmove/assets/img/esm-logo.png`'],
			['`license_url`', 'URL', '`\'\'`', '로그인 화면 [License] 링크 주소', '비우면 Zabbix 기본 링크']
		]
	},
	{
		file: 'ui/local/conf/brand.conf.php (견본 brand.conf.example.php)',
		used: '로그인 화면, 사이드바 로고 (Zabbix 7.0 코어 기능)',
		reader: '코어 `CBrandHelper`',
		desc: '로고와 하단 문구를 바꾼다. 이 파일이 있으면 코어가 "브랜드 변경" 상태가 되어 Support / Integrations 메뉴와 화면별 도움말(?) 링크가 숨겨진다. 이미지 표시 크기는 `assets/css/dmove.css` 에서 조절한다.',
		vars: [
			['`BRAND_LOGO`', '경로', '`./modules/dmove/assets/img/logo_login.png`', '로그인 화면 로고', '권장 114 × 30 px'],
			['`BRAND_LOGO_SIDEBAR`', '경로', '`./modules/dmove/assets/img/logo_sidebar.png`', '사이드바 왼쪽 위 로고', '권장 91 × 24 px (어두운 바탕용)'],
			['`BRAND_LOGO_SIDEBAR_COMPACT`', '경로', '`./modules/dmove/assets/img/logo_compact.png`', '사이드바를 접었을 때 로고', '권장 24 × 24 px'],
			['`BRAND_FOOTER`', '문자열', '(사용 안 함)', '화면 아래 저작권 문구', '주석을 풀어 사용'],
			['`BRAND_HELP_URL`', 'URL', '(사용 안 함)', '로그인 화면 [Help] 링크', '주석을 풀어 사용']
		]
	}
];
