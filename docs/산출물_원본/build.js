// Zabbix 7.0.26 커스텀 화면 개발 결과서 워드 생성
// 실행: node build.js <출력.docx>  (화면 내용: screens_data.js, 설정 변수: conf_data.js)
const fs = require('fs');
const {
	Document, Packer, Paragraph, TextRun, Table, TableRow, TableCell, WidthType, ShadingType,
	AlignmentType, HeadingLevel, LevelFormat, PageOrientation, BorderStyle, PageBreak,
	TableOfContents, Footer, PageNumber, Header
} = require('docx');

const FONT = 'Malgun Gothic';
const MONO = 'Consolas';
const CONTENT_W = 16838 - 2 * 1000; // A4 가로, 좌우 여백 1000
const HEAD_FILL = 'D9E2F3';
const SUB_FILL = 'F2F2F2';

// `코드` 부분은 고정폭 글꼴로
function runs(text, opts = {}) {
	const parts = String(text).split('`');
	return parts.filter((p, i) => p !== '' || i === 0).map((p, i) => new TextRun({
		text: p,
		font: i % 2 === 1 ? MONO : FONT,
		size: opts.size || (i % 2 === 1 ? 17 : 18),
		bold: opts.bold,
		color: opts.color
	}));
}

const P = (text, opts = {}) => new Paragraph({
	children: runs(text, opts), spacing: {before: 40, after: 80}, alignment: opts.align
});
const H1 = (t) => new Paragraph({heading: HeadingLevel.HEADING_1, children: [new TextRun({text: t, font: FONT})]});
const H2 = (t) => new Paragraph({heading: HeadingLevel.HEADING_2, children: [new TextRun({text: t, font: FONT})]});
const H3 = (t) => new Paragraph({heading: HeadingLevel.HEADING_3, children: [new TextRun({text: t, font: FONT})]});
const B = (t) => new Paragraph({numbering: {reference: 'bul', level: 0}, children: runs(t), spacing: {after: 40}});
const BREAK = () => new Paragraph({children: [new PageBreak()]});

const border = {style: BorderStyle.SINGLE, size: 4, color: 'A6A6A6'};
const borders = {top: border, bottom: border, left: border, right: border};

// ratios: 열 너비 비율
function table(headers, rows, ratios) {
	const total = ratios.reduce((a, b) => a + b, 0);
	const widths = ratios.map(r => Math.floor(CONTENT_W * r / total));
	widths[widths.length - 1] += CONTENT_W - widths.reduce((a, b) => a + b, 0);

	const cell = (text, i, head, fill) => new TableCell({
		borders,
		width: {size: widths[i], type: WidthType.DXA},
		shading: fill ? {fill, type: ShadingType.CLEAR, color: 'auto'} : undefined,
		margins: {top: 50, bottom: 50, left: 90, right: 90},
		children: String(text).split('\n').map(line => new Paragraph({
			children: runs(line, {bold: head}), spacing: {before: 0, after: 0}
		}))
	});

	return new Table({
		width: {size: CONTENT_W, type: WidthType.DXA},
		columnWidths: widths,
		rows: [
			new TableRow({tableHeader: true, children: headers.map((h, i) => cell(h, i, true, HEAD_FILL))}),
			...rows.map(r => new TableRow({
				children: r.map((c, i) => cell(c, i, false, i === 0 ? SUB_FILL : null))
			}))
		]
	});
}
const GAP = () => new Paragraph({children: [], spacing: {after: 120}});

// ─────────────────────────────────────────────────────────────────────────────
// 데이터
// ─────────────────────────────────────────────────────────────────────────────
const M = 'ui/modules/dmove/';
const screens = require('./screens_data.js');
const confs = require('./conf_data.js');

const body = [];

// 표지
body.push(
	new Paragraph({children: [], spacing: {before: 2400}}),
	new Paragraph({alignment: AlignmentType.CENTER, children: [new TextRun({text: 'Zabbix 7.0.26 커스텀 화면 개발 결과서', font: FONT, size: 48, bold: true})]}),
	new Paragraph({alignment: AlignmentType.CENTER, spacing: {before: 200}, children: [new TextRun({text: '화면별 구현 · 호출 API · 조회 데이터 · 설정 파일', font: FONT, size: 32})]}),
	new Paragraph({children: [], spacing: {before: 1600}}),
	new Paragraph({alignment: AlignmentType.CENTER, children: [new TextRun({text: '모듈: DMove Custom (dmove) 1.3.0', font: FONT, size: 22})]}),
	new Paragraph({alignment: AlignmentType.CENTER, children: [new TextRun({text: '작성일: 2026-12-03', font: FONT, size: 22})]}),
	BREAK(),
	new Paragraph({children: [new TextRun({text: '목차', font: FONT, size: 28, bold: true})], spacing: {after: 120}}),
	new TableOfContents('목차', {hyperlink: true, headingStyleRange: '1-2'}),
	BREAK()
);

// 1. 개요
body.push(
	H1('1. 개요'),
	H2('1.1 목적과 범위'),
	P('Zabbix 7.0.26 에 커스텀 화면 10종과 로그인 추가 인증(OTP / MPASS), 로고, 사이드바 링크를 개발하였다. 이 문서는 화면마다 구성 소스, 처리 흐름, 호출하는 Zabbix API, 직접 조회하는 DB 표, 사용하는 아이템 키, 설정 파일 변수를 정리한다.'),
	H2('1.2 개발 방식'),
	table(['구분', '내용'], [
		['형태', 'Zabbix 7.0 프런트엔드 모듈 (`ui/modules/dmove`). 관리 > 일반 > 모듈 에서 활성화'],
		['화면 등록', '`manifest.json` 의 `actions` 에 액션 이름 → 컨트롤러 / 뷰 / 레이아웃을 등록'],
		['메뉴', '`Module.php` 에서 인벤토리 / 보고서 / 유저 메뉴에 항목 추가. 사용자 역할에 해당 메뉴가 있을 때만 표시'],
		['처리 구조', '컨트롤러(`actions/`: 입력 검증, 권한, 데이터 준비) → 뷰(`views/`: 화면 출력). 조회·집계 로직은 `includes/` 에 분리해 화면과 내보내기가 같은 로직을 씀'],
		['데이터 조회', 'Zabbix API (`API::Host()->get()` 등) 우선. 사용자 권한이 그대로 적용된다. 집계·대량 조회만 DB 를 직접 읽고, 값은 `zbx_dbstr()`, `dbConditionId()` 로 감싼다'],
		['고객 환경 값', '아이템 키, 트리거 태그, ITSM 표 위치, 판정 기준, 업무시간, 한도 등은 `conf/*.php` 설정 파일에 둔다 (7장)'],
		['입력 검증 / 권한', '모든 액션이 `checkInput()` 규칙 검증과 `checkPermissions()` 역할 검사를 거친다. 게스트 차단. 저장 액션은 CSRF 검사'],
		['화면 문구', '`lang/ko.php` + `Lang::t()` 로 한국어 표시'],
		['화면 모양', '`assets/css/dmove.css` (Zabbix 기본 테마는 그대로)'],
		['내보내기', '공용 부품 `includes/export/*` (CSV). 대용량은 스트리밍(`layout.stream`)'],
		['코어 수정', '로그인 화면만 코어 파일 2개에 짧은 패치 (5장). 그 밖의 코어 파일은 수정하지 않음']
	], [2, 11]),
	GAP(),
	H2('1.3 화면 목록'),
	table(['메뉴', '화면', '액션', '주요 데이터'], [
		['인벤토리', 'SW 인벤토리', '`swinventory.list` (+ `.export`, `.agent`, `.agent.save`)', 'ITSM 표, 호스트 인벤토리, Agent 상태 표'],
		['보고서', '서버 시간 확인', '`uptime.list`', '`system.uptime` 최근 값'],
		['보고서', '저사용 서버 사용현황', '`lowserver.list` (+ `.export`)', 'CPU 사용률 `trends`'],
		['보고서', '고사용 서버 사용현황', '`highserver.list` (+ `.export`)', 'CPU 사용률 `trends`'],
		['보고서', '성능 데이터 추세 분석', '`perftrend.list` (+ `.graph`, `.export`)', '사용자 지정 아이템 이력 / 트렌드'],
		['보고서', '일일점검', '`dailycheck.list` (+ `.top`)', '트리거 태그, 장애 이벤트, CPU/메모리 `trends`'],
		['보고서', 'Peak 이벤트 분석', '`peakevent.list` (+ `.export`)', '트리거 이벤트'],
		['보고서', '윈도우즈 패치 현황', '`winpatch.list` (+ `.export`, `.detail`)', '패치 목록 파일 아이템 이력'],
		['보고서', 'CPU/Memory 전체 사용률 추출', '`usageexport.list` (+ `.export`)', 'CPU/메모리 `history`'],
		['유저', '장기 미접속 계정 현황', '`userunconnect.list`', '세션, 감사 로그'],
		['(로그인)', '로그인 OTP / MPASS', '`index.php` 처리', '외부 인증 서버 (5장)'],
		['(사이드바)', 'Agent 설치파일 / 사용자매뉴얼 링크', '`Module.php`', '`conf/sidebar.conf.php`']
	], [1.3, 2.8, 4.2, 4.2]),
	BREAK()
);

// 2. 모듈 폴더 구조
body.push(
	H1('2. 모듈 폴더 구조'),
	P('모든 파일은 `ui/modules/dmove/` 아래에 있다. 액션 하나는 "컨트롤러(actions) → 뷰(views) → 레이아웃" 순으로 처리된다.'),
	table(['폴더 / 파일', '역할'], [
		['`manifest.json`', '모듈 정보와 액션 등록 (액션 이름 → 컨트롤러, 뷰, 레이아웃), CSS 등록'],
		['`Module.php`', '메뉴 추가 (인벤토리 / 보고서 / 유저), 사이드바 아래 링크, 시간 선택기 프로파일 등록'],
		['`actions/`', '컨트롤러. 입력 검증(`checkInput`), 권한(`checkPermissions`), 데이터 준비. 화면별 폴더'],
		['`views/`', '화면 출력. `views/js/` 는 화면 전용 스크립트, `views/export/` 는 파일 내려받기 레이아웃'],
		['`includes/`', '데이터 조회·집계 부품 (6장)'],
		['`includes/export/`', 'CSV / zip 만들기, 내보내기 버튼'],
		['`includes/filter/HostFilter.php`', '호스트 그룹 / 호스트 필터 (저장, API 조건, 화면 표시)'],
		['`conf/`', '설정 파일 (7장)'],
		['`lang/ko.php`, `includes/Lang.php`', '한국어 문구'],
		['`assets/css/dmove.css`', '모듈 화면 모양, 성능 추세 다크 테마, 로고 크기'],
		['`assets/js/login.js`', '로그인 화면 스크립트 (OTP 입력 확인, MPASS 승인 대기)'],
		['`sql/extends_agent.sql`', 'Agent 상태 표 생성 SQL (DB 계정에 CREATE 권한이 없을 때 DBA 가 실행)'],
		['`template/`', '새 화면 개발용 견본 (운영에는 쓰지 않음)']
	], [3, 8]),
	BREAK()
);

// 3. 화면별
body.push(H1('3. 화면별 구현'));
screens.forEach((s, idx) => {
	body.push(
		H2(`3.${idx + 1} ${s.title}`),
		table(['항목', '내용'], s.info, [2, 11]),
		H3('소스 구성'),
		P(`경로는 \`${M}\` 기준이다.`, {size: 16, color: '595959'}),
		table(['파일', '역할'], s.files, [5, 8]),
		H3('처리 흐름'),
		table(['순서', '처리'], s.flow.map((f, i) => [String(i + 1), f]), [0.7, 12.3]),
		H3('호출 API'),
		table(['API', '주요 파라미터', '용도'], s.api, [2.6, 7, 3.4])
	);
	if (s.sql.length) {
		body.push(H3('DB 직접 조회'), table(['대상 표', '조회 내용', '용도'], s.sql, [3, 7, 3]));
	}
	else {
		body.push(H3('DB 직접 조회'), P('없음 (모두 Zabbix API 로 조회)'));
	}
	if (s.items.length) {
		const head = s.itemsHead;
		body.push(H3(head.length === 2 ? '사용 데이터' : '아이템 키 / 조회 기준'),
			table(head, s.items, head.length === 2 ? [4, 9] : [6, 3, 4]));
	}
	body.push(
		H3('화면 열 / 저장 값 / 설정'),
		table(['구분', '내용'], [
			['화면 열', s.columns],
			['사용자 프로파일', s.profile],
			['설정 파일', s.conf.join(', ') + ' (7장)']
		], [2, 11]),
		BREAK()
	);
});

// 4. 공통 처리
body.push(
	H1('4. 공통 처리'),
	table(['구분', '내용'], [
		['호스트 그룹 / 호스트 필터', '`includes/filter/HostFilter.php`. 선택값을 프로파일(`<화면>.filter.groupids`, `.hostids`)에 저장하고, API 조건 `groupids`(하위 그룹 포함), `hostids` 로 넘긴다.'],
		['대표 IP', '`includes/HostHelper.php` `mainIp()`. Agent 기본 인터페이스 → 다른 종류의 기본 인터페이스 → 그 밖의 인터페이스 순으로 첫 IP.'],
		['ITSM Description', '`includes/ItsmRepository.php`. ITSM 표의 `ci_name` 을 호스트 표시명과 대소문자 무시로 비교해 `description` 을 붙인다. 값이 없으면 빨간 "-" 와 안내 말풍선.'],
		['정렬 / 페이징', 'Zabbix 코어 `CArrayHelper::sort`, `CPagerHelper::paginate` (관리 > 일반 > GUI 의 "검색/필터 결과 제한" 적용)'],
		['CSV 내보내기', '`includes/export/*`. 액션 이름이 `.export` 로 끝나면 내보내기. 파일명 `<이름>_YYYYmmdd_HHMMSS.csv`, UTF-8 BOM, 수식으로 해석될 값(`= + - @` 로 시작) 앞에 `\'` 추가'],
		['대용량 내보내기', '`views/export/layout.stream.php` + `includes/export/ZipStreamWriter.php`. 서버에 파일을 만들지 않고 DB 에서 읽는 대로 전송, 필요하면 zip 으로 나눔'],
		['집계 캐시', '`includes/UsageCache.php`. 웹 서버 임시 폴더 `dmove_cache` 에 집계 결과를 `cache_seconds`(300초) 동안 저장'],
		['보관 기간 경고', 'Zabbix 하우스키핑 설정(트렌드/이력/감사 로그/세션 보관 기간)보다 조회 기간이 길면 노란 경고 표시']
	], [3, 10]),
	BREAK()
);

// 5. 로그인, 로고, 사이드바
body.push(
	H1('5. 로그인 / 로고 / 사이드바'),
	H2('5.1 로그인 추가 인증 (OTP, MPASS)'),
	P('로그인 화면은 모듈이 로드되기 전에 동작하므로 코어 파일 2개에 짧은 패치(`DMOVE-PATCH`)를 넣고, 실제 로직은 모듈 파일에 둔다. `conf/login.conf.php` 가 없거나 `enabled=false` 면 Zabbix 기본 로그인으로 동작한다.'),
	H3('소스 구성'),
	table(['파일', '역할'], [
		['`includes/LoginAuth.php`', '설정 읽기, OTP 확인, MPASS 요청 / 결과 / 취소, 인증 서버 호출(HTTP POST), 로그 기록'],
		['`includes/LoginAuthView.php`', '로그인 화면 부품: OTP 입력 칸, MPASS 체크, 로고 아래 그림, [License] 링크, MPASS 대기 창'],
		['`assets/js/login.js`', 'OTP 입력 확인, MPASS 요청 → 5초마다 결과 확인 → 승인 시 이동, 대기 시간 초과 / 취소 처리'],
		['코어 `ui/index.php` (패치 3곳)', '입력값 `otp`, `dmove_mpass` 추가 / MPASS 요청을 `LoginAuth::handleMpass()` 로 / 비밀번호 로그인 성공 뒤 `LoginAuth::verifyOtpOrLogout()`'],
		['코어 `ui/include/views/general.login.php` (패치 6곳)', 'OTP 칸, MPASS 체크, 로고 아래 그림, [License] 링크, MPASS 대기 창과 스크립트, `dmove.css` 연결']
	], [5, 8]),
	H3('OTP 로그인 흐름'),
	table(['순서', '처리'], [
		['1', '아이디 / 비밀번호 / OTP 번호를 입력해 로그인한다.'],
		['2', 'Zabbix 비밀번호 확인(`CWebUser::login`)이 성공한 경우에만 OTP 서버를 호출한다. OTP 가 비어 있으면 실패.'],
		['3', '`otp_url` 로 POST: `CompanyCode`, `ID`(아이디), `OTP`, `IP`(사용자 IP), `asstsq`, `sysIP`(`host_ip`).'],
		['4', '응답이 정확히 `0` 이면 성공 → Zabbix 로그인 처리를 계속한다(Zabbix 2단계 인증이 설정된 사용자는 그 인증도 거친다).'],
		['5', '실패하면 방금 만든 세션을 무효로 하고 "OTP 인증을 실패하였습니다." 를 표시한다.']
	], [0.7, 12.3]),
	H3('MPASS 로그인 흐름'),
	table(['순서', '처리'], [
		['1', 'MPASS 를 체크하고 아이디 / 비밀번호로 로그인하면 스크립트가 `index.php?dmove_mpass=request` 로 보낸다 (비밀번호는 이때 한 번만 전송).'],
		['2', '비밀번호 확인 성공 시 세션을 "확인 필요" 상태로 만든다 (이 상태로는 화면 / API 사용 불가). Zabbix 2단계 인증이 설정된 사용자는 MPASS 를 쓸 수 없다.'],
		['3', '`mpass_auth_url` 로 POST: `uid`(아이디), `aip`(`host_ip`), `type=A`, `cid`(빈 값), `asstsq`. 응답 `1:<cid>` 면 접수.'],
		['4', '화면에 대기 창을 띄우고 5초마다 `dmove_mpass=result` 로 확인한다. 서버는 `mpass_conf_url` 로 `uid`, `fid`(cid) 를 POST 하고 응답이 `S` 면 승인.'],
		['5', '승인되면 세션을 "활성" 으로 바꾸고 첫 화면으로 이동한다.'],
		['6', '[취소] 또는 `mpass_wait`(30초) 초과 시 `mpass_auth_url` 로 `type=C` 취소를 보내고 대기 세션을 지운다.']
	], [0.7, 12.3]),
	H3('인증 서버 연동 사양'),
	table(['호출', '주소 (설정 키)', '요청 값 (POST, form-urlencoded)', '성공 응답'], [
		['OTP 확인', '`otp_url`', '`CompanyCode`, `ID`, `OTP`, `IP`, `asstsq`, `sysIP`', '`0`'],
		['MPASS 요청', '`mpass_auth_url`', '`uid`, `aip`, `type=A`, `cid=\'\'`, `asstsq`', '`1:<cid>`'],
		['MPASS 결과', '`mpass_conf_url`', '`uid`, `fid=<cid>`', '`S` (그 밖은 대기)'],
		['MPASS 취소', '`mpass_auth_url`', '`uid`, `aip`, `type=C`, `cid=<cid>`, `asstsq`', '-']
	], [2, 2.5, 6, 2.5]),
	P('연결 제한 `connect_timeout`(5초), 응답 제한 `timeout`(10초). HTTPS 인증서 확인은 `ssl_verify` / `ca_file` 로 설정한다. 로그는 `log_path` 의 `OTP_YYYY-MM-DD.log` 에 `시각::종류|ID=..|IP=..|RESULT=응답` 형식으로 남는다(OTP 번호와 비밀번호는 기록하지 않음).'),
	H2('5.2 로고'),
	table(['항목', '내용'], [
		['설정', 'Zabbix 7.0 코어 기능 `ui/local/conf/brand.conf.php` (`BRAND_LOGO`, `BRAND_LOGO_SIDEBAR`, `BRAND_LOGO_SIDEBAR_COMPACT`). 이미지는 `assets/img/`'],
		['크기', '`assets/css/dmove.css` 의 `width` 값 (로그인 114, 사이드바 91, 접은 사이드바 24 px)'],
		['로그인 화면', '로그인 전에는 모듈 CSS 가 로드되지 않으므로 `general.login.php` 패치에서 `dmove.css` 를 연결']
	], [2, 11]),
	H2('5.3 사이드바 아래 메뉴'),
	table(['항목', '내용'], [
		['소스', '`Module.php` 의 `addSidebarLinks()` + `conf/sidebar.conf.php`'],
		['내용', '"Agent 설치파일"(`agent/agent.zip`), "사용자매뉴얼"(`user_manual.zip`) 링크를 "사용자 설정" 위에 추가(새 창). 코어 Support, Integrations, Help 메뉴는 제외'],
		['파일 위치', 'zip 파일은 Zabbix 웹 폴더(zabbix.php 위치)의 해당 경로에 둔다']
	], [2, 11]),
	BREAK()
);

// 6. 코어 패치 + 공통 부품
body.push(
	H1('6. 코어 파일 패치 / 공통 부품'),
	H2('6.1 코어 파일 패치'),
	P('수정한 코어 파일은 아래 2개뿐이다. 모든 수정은 `// DMOVE-PATCH BEGIN` ~ `// DMOVE-PATCH END` 로 표시했고, 위치는 `docs/CORE_PATCHES.md` 에 정리했다. Zabbix 버전을 올릴 때 이 2개 파일에 패치를 다시 적용한다.'),
	table(['코어 파일', '수정 곳', '내용'], [
		['`ui/index.php`', '3곳', '입력값 `otp`, `dmove_mpass` 추가 / MPASS 요청·결과·취소를 `LoginAuth::handleMpass()` 로 / 비밀번호 로그인 성공 뒤 `LoginAuth::verifyOtpOrLogout()`'],
		['`ui/include/views/general.login.php`', '6곳', '`LoginAuthView` 불러오기 / 로고 아래 그림 / OTP 칸과 MPASS 체크 (켜졌을 때 "30일 기억" 대신) / [License] 링크 / MPASS 대기 창과 스크립트 / `dmove.css` 연결']
	], [3.5, 1.2, 9]),
	H2('6.2 공통 부품 (includes)'),
	table(['파일', '역할', '쓰는 화면'], [
		['`ItsmRepository.php`', 'ITSM 목록 조회, 호스트명 → Description', 'SW 인벤토리, 서버 시간, 저사용/고사용, Top 10, 윈도우즈 패치'],
		['`HostHelper.php`', '대표 IP 고르기', '저사용/고사용, Top 10, Peak 이벤트, 윈도우즈 패치'],
		['`filter/HostFilter.php`', '호스트 그룹/호스트 필터', '목록 화면 대부분'],
		['`ServerUsageService.php`', 'CPU/메모리 아이템 찾기, `trends` 집계', '저사용, 고사용, Top 10'],
		['`ServerUsageThresholds.php`', '[기준설정] 값 읽기/저장', '저사용, 고사용'],
		['`UsageCache.php`', '집계 결과 캐시', '저사용, 고사용, Top 10'],
		['`SwInventoryService.php`, `SoftwareResolver.php`, `AgentStatusRepository.php`', 'SW 인벤토리 조회, 값 결정, Agent 상태 표', 'SW 인벤토리'],
		['`PerfTrendService.php`', '데이터 셋, 그래프, CSV', '성능 데이터 추세 분석'],
		['`WinPatchService.php`', '패치 목록 조회, 표 나누기', '윈도우즈 패치'],
		['`UsageExportService.php`', '사용률 원본 추출, 스트리밍', 'CPU/Memory 사용률 추출'],
		['`export/*`', 'CSV / zip, 내보내기 버튼', '내보내기가 있는 화면'],
		['`LoginAuth.php`, `LoginAuthView.php`', '로그인 추가 인증', '로그인'],
		['`Lang.php`', '한국어 문구', '전체']
	], [4.5, 4.5, 4]),
	BREAK()
);

// 7. 설정 파일
body.push(
	H1('7. 설정 파일'),
	P('설정 파일은 모두 PHP 배열을 돌려주는 파일이다(`return [ ... ];`). 화면을 열 때마다 다시 읽으므로 값을 고치면 다음 조회부터 바로 반영된다. 표 이름처럼 영문자/숫자/밑줄만 허용하는 값에 다른 글자가 있으면 그 값은 무시하고 "설정 안 됨" 으로 처리한다.'),
	table(['파일', '쓰는 화면'], confs.map(c => [c.file.replace(/^(\S+)/, '`$1`'), c.used]), [5, 8]),
	GAP()
);
confs.forEach((c, i) => {
	body.push(
		H2(`7.${i + 1} ${c.file}`),
		table(['항목', '내용'], [
			['쓰는 화면', c.used],
			['읽는 소스', c.reader],
			['설명', c.desc]
		], [2, 11]),
		GAP(),
		table(['변수', '형식', '기본값', '의미', '값을 바꾸면 / 적는 법'], c.vars, [2.6, 1.6, 3.2, 3.4, 4.2]),
		GAP()
	);
});
body.push(BREAK());

// 8. 설치 시 설정
body.push(
	H1('8. 설치 / 운영 설정 절차'),
	table(['순서', '작업', '내용'], [
		['1', '모듈 배치', '`ui/modules/dmove` 폴더를 Zabbix 웹 폴더의 `modules/` 아래에 복사 → 관리 > 일반 > 모듈 에서 [디렉터리 스캔] 후 "DMove Custom" 활성화'],
		['2', '코어 패치', '`ui/index.php`, `ui/include/views/general.login.php` 에 `DMOVE-PATCH` 적용 (로그인 추가 인증을 쓸 때)'],
		['3', 'ITSM 연동', '`conf/itsm.conf.php` 에 ITSM 표의 스키마 / 표 이름 입력. Zabbix DB 계정에 SELECT 권한 부여'],
		['4', 'Agent 상태 표', 'SW 인벤토리를 처음 열 때 자동 생성. DB 계정에 CREATE 권한이 없으면 `sql/extends_agent.sql` 실행'],
		['5', '아이템 키 / 태그', '`serverusage.conf.php`, `usageexport.conf.php`, `winpatch.conf.php`, `dailycheck.conf.php` 의 값이 운영 템플릿의 아이템 키 / 트리거 태그와 같은지 확인'],
		['6', '로그인 인증', '`conf/login.conf.example.php` 를 `login.conf.php` 로 복사해 인증 서버 주소와 회사 정보 입력, `enabled=true`. 웹 서버 계정만 읽도록 권한 설정. Zabbix 서버 IP 를 인증 서버 허용 목록에 등록'],
		['7', '로고 / 사이드바', '`ui/local/conf/brand.conf.php` 작성, 로고 이미지를 `assets/img/` 에 배치. 사이드바 zip 파일을 웹 폴더에 배치'],
		['8', '역할 권한', '관리 > 유저 > 역할 에서 화면별 메뉴 권한 확인 (SW 인벤토리: 인벤토리 > 호스트, 장기 미접속: 유저 > 유저)']
	], [0.7, 2.3, 10])
);

const doc = new Document({
	creator: 'DMove',
	title: 'Zabbix 7.0.26 커스텀 화면 개발 결과서',
	styles: {
		default: {document: {run: {font: FONT, size: 18}}},
		paragraphStyles: [
			{id: 'Heading1', name: 'Heading 1', basedOn: 'Normal', next: 'Normal', quickFormat: true,
				run: {font: FONT, size: 30, bold: true, color: '1F3864'},
				paragraph: {spacing: {before: 240, after: 160}, keepNext: true, outlineLevel: 0}},
			{id: 'Heading2', name: 'Heading 2', basedOn: 'Normal', next: 'Normal', quickFormat: true,
				run: {font: FONT, size: 24, bold: true, color: '2F5496'},
				paragraph: {spacing: {before: 200, after: 120}, keepNext: true, outlineLevel: 1}},
			{id: 'Heading3', name: 'Heading 3', basedOn: 'Normal', next: 'Normal', quickFormat: true,
				run: {font: FONT, size: 20, bold: true, color: '404040'},
				paragraph: {spacing: {before: 160, after: 80}, keepNext: true, outlineLevel: 2}}
		]
	},
	numbering: {config: [{reference: 'bul', levels: [{level: 0, format: LevelFormat.BULLET, text: '•',
		alignment: AlignmentType.LEFT, style: {paragraph: {indent: {left: 500, hanging: 260}}}}]}]},
	sections: [{
		properties: {page: {
			size: {width: 11906, height: 16838, orientation: PageOrientation.LANDSCAPE},
			margin: {top: 900, bottom: 900, left: 1000, right: 1000}
		}},
		headers: {default: new Header({children: [new Paragraph({alignment: AlignmentType.RIGHT,
			children: [new TextRun({text: 'Zabbix 7.0.26 커스텀 화면 개발 결과서', font: FONT, size: 14, color: '808080'})]})]})},
		footers: {default: new Footer({children: [new Paragraph({alignment: AlignmentType.CENTER,
			children: [new TextRun({children: [PageNumber.CURRENT], font: FONT, size: 16})]})]})},
		children: body
	}]
});

Packer.toBuffer(doc).then(buf => {
	fs.writeFileSync(process.argv[2], buf);
	console.log('written', buf.length);
});
