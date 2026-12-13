// 에이전트 업그레이드 화면 설명서 워드 생성
// 실행: NODE_PATH=$(npm root -g) node agentupgrade_build.js <출력.docx>
const fs = require('fs');
const path = require('path');
const {
	Document, Packer, Paragraph, TextRun, Table, TableRow, TableCell, WidthType, ShadingType, AlignmentType,
	HeadingLevel, LevelFormat, PageOrientation, BorderStyle, PageBreak, TableOfContents, Footer, PageNumber, ImageRun
} = require('docx');

const TITLE = 'Zabbix 에이전트 업그레이드 설명서';
const FONT = 'Malgun Gothic', MONO = 'Consolas';
const CONTENT_W = 16838 - 2 * 1000;
const HEAD_FILL = 'D9E2F3', SUB_FILL = 'F2F2F2';
const MODULE = path.join(__dirname, '../../ui/modules/agentupgrade');

// 실패 유형과 조치는 코드(Rules.php)의 문구를 그대로 쓴다. 화면, 로그, 설명서가 같은 말을 하게.
const rules = fs.readFileSync(path.join(MODULE, 'includes/Rules.php'), 'utf8');
const types = Object.fromEntries([...rules.matchAll(/const (FAIL_\w+) = '([^']+)'/g)].map(m => [m[1], m[2]]));
const hints = [...rules.matchAll(/self::(FAIL_\w+) => '([^']+)',?\n/g)].map(m => [types[m[1]], m[2]]);

const runs = (text, o = {}) => String(text).split('`').filter((p, i) => p !== '' || i === 0).map((p, i) =>
	new TextRun({text: p, font: i % 2 ? {ascii: MONO, hAnsi: MONO, eastAsia: FONT} : FONT, size: i % 2 ? 19 : 20, bold: o.bold}));
const P = t => new Paragraph({children: runs(t), spacing: {before: 40, after: 100}});
const H = (level, t, brk) => new Paragraph({heading: level, pageBreakBefore: !!brk, children: [new TextRun({text: t, font: FONT})]});
const H1 = t => H(HeadingLevel.HEADING_1, t, true);
const H2 = t => H(HeadingLevel.HEADING_2, t);
const B = t => new Paragraph({numbering: {reference: 'bul', level: 0}, children: runs(t), spacing: {after: 50}});
let list = 0;
const N = (...items) => { list++; return items.map(t => new Paragraph({numbering: {reference: 'num', level: 0, instance: list}, children: runs(t), spacing: {after: 60}})); };
const GAP = () => new Paragraph({children: [], spacing: {after: 80}});
const line = {style: BorderStyle.SINGLE, size: 4, color: 'A6A6A6'};
const borders = {top: line, bottom: line, left: line, right: line};

function table(headers, rows, ratios) {
	const total = ratios.reduce((a, b) => a + b, 0);
	const w = ratios.map(r => Math.floor(CONTENT_W * r / total));
	w[w.length - 1] += CONTENT_W - w.reduce((a, b) => a + b, 0);
	const cell = (t, i, head, fill) => new TableCell({
		borders, width: {size: w[i], type: WidthType.DXA},
		shading: fill ? {fill, type: ShadingType.CLEAR, color: 'auto'} : undefined,
		margins: {top: 60, bottom: 60, left: 100, right: 100},
		children: String(t).split('\n').map(l => new Paragraph({children: runs(l, {bold: head}), spacing: {before: 0, after: 0}}))
	});
	return new Table({
		width: {size: CONTENT_W, type: WidthType.DXA}, columnWidths: w,
		rows: [
			new TableRow({tableHeader: true, cantSplit: true, children: headers.map((h, i) => cell(h, i, true, HEAD_FILL))}),
			...rows.map(r => new TableRow({cantSplit: true, children: r.map((c, i) => cell(c, i, false, i === 0 ? SUB_FILL : null))}))
		]
	});
}
const code = text => new Table({
	width: {size: CONTENT_W, type: WidthType.DXA}, columnWidths: [CONTENT_W],
	rows: [new TableRow({cantSplit: true, children: [new TableCell({
		borders, width: {size: CONTENT_W, type: WidthType.DXA}, shading: {fill: 'F7F7F7', type: ShadingType.CLEAR, color: 'auto'},
		margins: {top: 80, bottom: 80, left: 140, right: 140},
		children: text.trim().split('\n').map(l => new Paragraph({spacing: {before: 0, after: 0},
			children: [new TextRun({text: l.replace(/\t/g, '    '), font: {ascii: MONO, hAnsi: MONO, eastAsia: FONT}, size: 18})]}))
	})]})]
});
const img = (name, alt) => new Paragraph({alignment: AlignmentType.CENTER, spacing: {before: 80, after: 40}, keepNext: true,
	children: [new ImageRun({type: 'png', data: fs.readFileSync(path.join(__dirname, 'img_agentupgrade', name)),
		transformation: {width: 860, height: 408}, altText: {title: alt, description: alt, name: alt}})]});
const CAP = t => new Paragraph({alignment: AlignmentType.CENTER, spacing: {after: 140}, children: [new TextRun({text: t, font: FONT, size: 18, color: '595959'})]});
const center = (t, size, bold, before) => new Paragraph({alignment: AlignmentType.CENTER, spacing: {before: before || 0}, children: [new TextRun({text: t, font: FONT, size, bold})]});

// 순서도: 칸과 화살표를 한 줄 표로
const flow = steps => {
	const arrow = 420, w = Math.floor((CONTENT_W - arrow * (steps.length - 1)) / steps.length);
	const none = {style: BorderStyle.NONE, size: 0, color: 'FFFFFF'}, off = {top: none, bottom: none, left: none, right: none};
	const widths = steps.flatMap((s, i) => i ? [arrow, w] : [w]);
	const text = (t, bold, size) => new Paragraph({alignment: AlignmentType.CENTER, spacing: {before: 0, after: 0}, children: [new TextRun({text: t, font: FONT, size, bold})]});
	return new Table({
		width: {size: widths.reduce((a, b) => a + b), type: WidthType.DXA}, columnWidths: widths,
		rows: [new TableRow({cantSplit: true, children: steps.flatMap(([title, sub], i) => [
			...(i ? [new TableCell({borders: off, width: {size: arrow, type: WidthType.DXA}, verticalAlign: 'center', children: [text('→', true, 24)]})] : []),
			new TableCell({borders, width: {size: w, type: WidthType.DXA}, shading: {fill: HEAD_FILL, type: ShadingType.CLEAR, color: 'auto'},
				margins: {top: 100, bottom: 100, left: 60, right: 60}, verticalAlign: 'center',
				children: [text(title, true, 20), ...sub.split('\n').map(l => text(l, false, 18))]})
		])})]
	});
};

const body = [];
const add = (...x) => body.push(...x.flat());

add(
	center(TITLE, 48, true, 2400),
	center('설치 · 사용 순서 · 실패 원인 찾기 · 설정', 30, false, 200),
	center('대상: Zabbix 7.0.26 화면 / 에이전트 5.x → 7.0.26', 22, false, 1600),
	center('작성일: 2026-12-13', 22),
	new Paragraph({children: [new PageBreak()]}),
	new Paragraph({children: [new TextRun({text: '목차', font: FONT, size: 28, bold: true})], spacing: {after: 120}}),
	new TableOfContents('목차', {hyperlink: true, headingStyleRange: '1-2'})
);

// ── 1 ──
add(
	H1('1. 무엇을 하는 화면인가'),
	P('서버마다 접속해서 하던 Zabbix 에이전트 업그레이드를 Zabbix 화면에서 한꺼번에 한다. 메뉴는 `관리 → 에이전트 업그레이드` 아래의 `현황판` 과 `일괄 업그레이드` 이고 Super admin 만 쓸 수 있다.'),
	H2('1.1 사용 순서'),
	flow([['1. 대상 고르기', '위쪽 필터'], ['2. 조사', '패치할 수 있는지\n확인만'], ['3. 설정', '파일, 경로,\n스크립트'], ['4. 패치', '1대 → 10대 → 나머지'], ['5. 결과 확인', '실패한 것만\n재시도']]),
	GAP(),
	H2('1.2 서버 한 대에서 일어나는 일'),
	flow([['1. 사전 확인', '권한, 설치 방식'], ['2. 시작', '스크립트 전달'], ['3. 내려받기', '웹 서버에서'], ['4. 설치', '새 파일로 교체'], ['5. 재기동', '에이전트 다시 시작'], ['6. 버전 확인', '7.0.26 이면 성공']]),
	GAP(),
	P('화면의 `순서` 열에 `4/6 설치` 처럼 나온다. 실패하면 어느 단계에서 멈췄는지 알 수 있다.'),
	H2('1.3 알아 둘 점'),
	B('패치 작업은 에이전트와 분리되어 대상 서버에서 혼자 돈다. 설치 중에 에이전트가 꺼져도 끊기지 않는다.'),
	B('창을 닫아도 웹 서버가 계속 진행한다. 로그아웃하면 멈추고, 다시 로그인해서 화면을 열면 이어진다.'),
	B('되돌리기 기능은 없다. OS 마다 한두 대로 먼저 시험한다.'),
	B('DB 에는 전용 표 `agent_upgrade` 하나만 만든다. Zabbix 원래 표의 구조는 바꾸지 않고, 스크립트 등록 버튼을 눌렀을 때만 Zabbix API 로 스크립트 다섯 개를 추가한다.')
);

// ── 2 ──
add(
	H1('2. 설치'),
	...N(
		'`agentupgrade` 폴더를 Zabbix 프론트엔드의 `modules/` 아래에 복사한다.',
		'패치 파일을 둘 폴더를 만들고 PHP 실행 계정에 쓰기 권한을 준다. 파일은 화면에서 올린다. (3.2)',
		'로그 폴더를 만들고 PHP 실행 계정(RHEL 은 보통 `apache`)에 쓰기 권한을 준다.',
		'`conf/agentupgrade.conf.php` 에서 `patch_dir` 와 `patch_url` 을 채운다.',
		'`관리 → 일반 → 모듈` 에서 [디렉토리 스캔] 을 누르고 "에이전트 업그레이드" 를 사용으로 바꾼다.',
		'메뉴를 열었을 때 위쪽에 노란 경고가 없으면 끝이다. 전용 표는 이때 자동으로 만들어진다.'
	),
	code(`
# 예시 (경로는 환경에 맞게)
cp -r agentupgrade /usr/share/zabbix/modules/
mkdir -p /usr/share/zabbix/agentpatch && chown apache /usr/share/zabbix/agentpatch   # 패치 파일을 두는 곳
mkdir -p /var/log/zabbix_agentupgrade
chown apache /var/log/zabbix_agentupgrade && chmod 750 /var/log/zabbix_agentupgrade

# conf/agentupgrade.conf.php
'patch_dir' => '/usr/share/zabbix/agentpatch',
'patch_url' => 'http://10.1.1.10/zabbix/agentpatch',
`),
	H(HeadingLevel.HEADING_2, '2.1 패치 폴더를 로그인 없이 열리게 하기', true),
	P('대상 서버는 로그인할 수 없으므로 `patch_url` 은 인증 없이 열려야 한다. Zabbix 로그인은 PHP 화면에만 있어서, 웹 폴더 아래의 일반 파일은 보통 그대로 열린다.'),
	B('웹 서버에 SSO 같은 인증이 따로 걸려 있으면 이 폴더만 빼야 한다. 아래는 예시이고 SSO 제품에 따라 제외 방법이 다르다.'),
	B('`Require ip` 에 대상 서버 대역만 적으면 다른 곳에서는 받을 수 없다.'),
	code(`
# Apache (예: /etc/httpd/conf.d/agentpatch.conf)
Alias /agentpatch /usr/share/zabbix/agentpatch
<Directory "/usr/share/zabbix/agentpatch">
    AuthType None
    Require ip 10.0.0.0/8
    Options -Indexes -ExecCGI
    AllowOverride None
    <FilesMatch "\\.ph">
        Require all denied
    </FilesMatch>
</Directory>

# Nginx
location ^~ /agentpatch/ {
    alias /usr/share/zabbix/agentpatch/;
    auth_basic off;
    allow 10.0.0.0/8;
    deny all;
}

# conf/agentupgrade.conf.php
'patch_url' => 'http://10.1.1.10/agentpatch',
`),
	B('SELinux 를 쓰면 `chcon -R -t httpd_sys_rw_content_t /usr/share/zabbix/agentpatch` 도 실행한다.'),
	B('화면의 [패치 파일 올리기 · 관리] 에서 [확인] 을 누르면 로그인 없이 열리는지 알려 준다.'),
	H(HeadingLevel.HEADING_2, '2.2 대상 서버 조건', true),
	table(['조건', '설명', '안 되면'], [
		['원격 명령 허용', '에이전트 설정에 `EnableRemoteCommands=1` 또는 `AllowKey=system.run[*]`', '원격 명령 꺼짐'],
		['설치 권한', '에이전트가 root(관리자)로 돌거나, 에이전트 계정이 설치 폴더에 쓸 수 있을 것.\n공식 rpm 은 기본이 `zabbix` 계정이라 그대로면 이 화면으로 패치할 수 없다', '권한 없음'],
		['내려받기 명령', 'curl, wget, perl 중 하나 (윈도우는 PowerShell)', '내려받기 명령 없음'],
		['웹 서버 접속', '대상 서버 → `patch_url` 주소로 접속', '웹 서버 접속 안 됨'],
		['에이전트 인터페이스', '호스트에 에이전트(10050) 인터페이스가 있을 것. active 전용은 안 됨', '에이전트 응답 없음']
	], [2, 7, 2])
);

// ── 3 ──
add(
	H1('3. 사용 방법'),
	H2('3.1 현황판'),
	img('5.png', '현황판'),
	CAP('사용 중인 호스트 전체의 전환율, 조사율, 단계별로 멈춘 서버가 한 화면에 나온다'),
	B('[전체 전수 조사] 를 누르면 모든 호스트의 OS, 에이전트 버전, 권한, 설치 방식을 확인한다. 퍼센트와 남은 시간이 바로 바뀐다.'),
	B('막대, 상태 버튼, 숫자를 누르면 아래 호스트 목록이 그 서버들만 보인다.'),
	B('단계별 현황의 [n대 다시 조사], [n대 다시 패치] 로 그 단계에서 멈춘 서버만 다시 실행한다. 패치는 1단계부터 다시 한다.'),
	new Paragraph({children: [new PageBreak()]}),
	img('6.png', '호스트 한 대의 이력'),
	CAP('호스트를 검색하고 사유를 누르면 조사, 파일 지정, 패치 이력이 시간순으로 나온다'),
	table(['상태', '뜻'], [
		['전환 완료', '에이전트가 목표 버전(7.0.26) 이상'], ['패치 중 · 대기', '패치하고 있거나 차례를 기다림'],
		['패치 가능', '조사를 통과했고 아직 패치 전'], ['확인 필요', '권한, 원격 명령, 접속 문제로 지금은 패치할 수 없음'],
		['패치 실패', '패치했지만 목표 버전이 되지 않음'], ['조사 전 · 조사 중', '아직 결과가 없음']
	], [1, 5]),
	H(HeadingLevel.HEADING_2, '3.2 패치 파일 올리기', true),
	img('7.png', '패치 파일 창'),
	CAP('[패치 파일 올리기 · 관리] 를 누르면 나오는 창'),
	...N(
		'내려받은 원래 이름 그대로 파일을 끌어 놓는다. 여러 개도 된다. 파일은 웹 서버 폴더에 저장되고 DB 에는 넣지 않는다.',
		'올린 뒤 나오는 SHA-256 이 Zabbix 홈페이지의 값과 같은지 본다.',
		'`로그인 없이 열리는지` 가 초록색인지 본다. 빨간색이면 2.1 을 본다.'
	),
	table(['실수', '막는 방법'], [
		['다른 종류의 파일, 깨진 파일, 로그인 화면이 저장된 파일', '이름과 파일 내용의 앞부분을 검사해 받지 않는다'],
		['올리다가 끊김', '끝까지 받은 파일만 목록에 나온다. 다시 올리면 된다'],
		['같은 이름을 덮어씀', '[덮어쓰기] 를 체크해야만 바뀐다'],
		['쓰고 있는 파일을 바꾸거나 지움', '패치 중이거나 대기 중인 서버가 있으면 막는다. 설정에 골라져 있는 파일은 지울 수 없다'],
		['누가 올렸는지 모름', '올리기와 지우기가 로그 파일에 사용자, SHA-256 과 함께 남는다']
	], [4, 7]),
	H(HeadingLevel.HEADING_2, '3.3 필터, 조사, 패치 설정', true),
	img('1.png', '조사가 끝난 화면'),
	CAP('조사를 마친 화면. 위쪽 순서도에 지금 단계가 파란 테두리로 보인다'),
	...N(
		'화면을 열면 전체 호스트가 나온다. 위쪽 필터로 대상을 좁힌다. 묶음 표와 호스트 목록이 함께 바뀐다.',
		'[n대 조사] 를 누른다. 대상 서버를 바꾸지 않고 확인만 한다.',
		'서버가 `RHEL 7 · 패키지`, `RHEL 7 · 압축` 처럼 묶인다. 묶음마다 패치 파일을 고른다.',
		'호스트마다 다른 파일을 쓰려면 아래 목록의 `패치 설정` 칸에서 고른다. 여러 대는 체크한 뒤 패치 창에서 고르고 [설정만 저장] 을 누른다.',
		'받을 경로와 스크립트는 패치 창에서 고른다. (3.5)'
	),
	table(['필터', '고를 수 있는 것'], [
		['호스트 검색', '이름, IP. 쉼표로 여러 개'],
		['호스트 그룹', 'Zabbix 호스트 그룹. 상위 그룹을 고르면 하위 그룹도 나온다'],
		['패치 여부', '패치 완료(7.0.26 이상), 패치 안 됨, 패치 중 · 대기'],
		['현재 에이전트 버전', '지금 설치된 버전'],
		['장애', '장애난 것 모두, 또는 이유별. 패치에 실패했거나 에이전트가 응답하지 않는 등 조사에 실패한 호스트'],
		['상세 필터', 'OS · 버전, 상태, 조사 결과, 단계']
	], [2, 7]),
	P('여러 필터를 고르면 모두 맞는 호스트만 나온다. 현황판에도 같은 필터가 있다. 호스트 목록은 10, 20, 50, 100대씩 나눠 볼 수 있다.'),
	P('설정은 DB 에 저장되어 다른 관리자에게도 보인다. 호스트별 설정이 묶음 설정보다 우선한다.'),
	H2('3.4 조사 결과 읽는 법'),
	table(['표시', '뜻', '할 일'], [
		['바로 가능', '에이전트가 root(관리자)이거나, 설치 폴더를 에이전트 계정이 바꿀 수 있다', '그대로 패치'],
		['sudo 필요', '에이전트 계정에는 권한이 없지만 비밀번호 없는 sudo 는 된다', '이 화면은 sudo 를 쓰지 않는다. 직접 설치'],
		['수동 필요', '권한, 내려받기 명령, 웹 서버 접속, 원격 명령 중 하나가 안 된다', '사유를 보고 고친 뒤 다시 조사하거나 직접 설치'],
		['조사 실패', '에이전트가 답하지 않거나 시간이 초과됐다', '에이전트 상태 확인 후 다시 조사']
	], [1.5, 6, 5]),
	new Paragraph({children: [new PageBreak()]}),
	H2('3.5 패치'),
	img('2.png', '패치 확인 창'),
	CAP('[n대 패치], [패치 / 재시도], [이 호스트만] 을 누르면 나오는 패치 창'),
	table(['고르는 것', '설명'], [
		['① 패치 파일', '웹 서버 폴더(`patch_dir`)의 파일 중에서 고른다'],
		['② 받을 경로', '대상 서버에서 파일을 둘 폴더. 예: `/zabbix/patch`. 비우면 작업 폴더. 없으면 만든다'],
		['③ 설치 스크립트', 'Zabbix 에 등록된 스크립트나 모듈의 스크립트. 고르지 않으면 파일 확장자에 맞는 것을 쓴다'],
		['④ 재기동', '`화면이 재기동`: 설치가 끝나면 화면이 한다\n`스크립트가 재기동까지 함`: 고른 스크립트 안에 재기동이 들어 있을 때']
	], [2, 9]),
	B('묶음 전체를 골랐으면 묶음 설정으로, 일부만 골랐으면 그 호스트들의 설정으로 저장된다.'),
	B('묶음마다 1대가 성공할 때까지 1대씩, 10대가 성공할 때까지 10대씩, 그 뒤에는 최대 50대씩 한다.'),
	B('한 묶음에서 2대가 연속 실패하면 그 묶음의 남은 서버는 건드리지 않고 자동으로 멈춘다.'),
	B('급하면 [대기 중인 것 중지] 를 누른다. 이미 시작한 서버는 끝까지 진행된다.'),
	new Paragraph({children: [new PageBreak()]}),
	H2('3.6 결과 확인과 재시도'),
	img('3.png', '패치 결과 화면'),
	CAP('성공과 실패가 섞인 결과. 실패한 서버는 단계와 이유가 바로 보인다'),
	...N(
		'`장애` 필터에서 `장애난 것 모두` 나 이유를 고른다. 멈춘 단계로 찾으려면 `상세 필터 → 단계` 를 쓴다.',
		'사유를 누르면 자세한 기록이 펼쳐진다. (4장)',
		'원인을 고치고 [n대 모두 체크] → [패치 / 재시도] 를 누른다.',
		'권한이나 설정을 바꾼 서버는 먼저 다시 조사한다.'
	)
);

// ── 4 ──
add(
	H1('4. 어디서, 무엇이, 왜 안 됐는지 찾기'),
	table(['보는 곳', '내용', '언제'], [
		['화면의 사유', '멈춘 단계, 실패 유형, 오류 문구, 조치 방법, 실제 실행한 스크립트, 출력', '가장 먼저'],
		['웹 서버 로그 파일', '`/var/log/zabbix_agentupgrade/agentupgrade.log`\n모든 서버의 요청, 시작, 단계, 결과가 시간순으로 남는다. 화면 아래 [로그 파일 내려받기] 로도 받는다', '여러 서버를 한꺼번에 볼 때, 보관할 때'],
		['대상 서버 로그', '리눅스 `/var/lib/zbx_agent_upgrade/log`\nAIX `/var/adm/zbx_agent_upgrade/log`\n윈도우 `C:\\Windows\\zbx_agent_upgrade\\log`\nroot 가 아닌 에이전트: 설치 폴더 안 `.zbx_agent_upgrade/log`', '에이전트가 응답하지 않아 화면에 출력이 없을 때'],
		['CSV', '화면 아래 [현재 상태 CSV], [전체 실행 기록 CSV]', '보고서를 만들 때']
	], [2, 8, 3]),
	H2('4.1 화면에서 보기'),
	img('4.png', '실패 상세 화면'),
	CAP('사유를 누른 모습. 4단계(설치)에서 멈췄고, 파일이 gzip 형식이 아니라는 것이 원인이다'),
	H2('4.2 로그 파일 읽기'),
	code(`
2026-12-13 21:40:06 [FAIL] 패치 | 호스트=au-linux5 | 단계=4/6 설치 | 실패 유형=설치 실패 | 사유=gzip: ... not in gzip format
    | 조치=출력의 오류 확인. 옛 에이전트는 그대로 떠 있음. ... | 파일=zabbix_agent-7.0.26-broken-linux.tar.gz
    | 버전=5.0.2 → 7.0.26 (현재 5.0.2) | 스크립트=upgrade_unix.sh + install_targz.sh
    | 대상 서버 로그=/var/lib/zbx_agent_upgrade/log | 실행번호=2070 | 사용자=Admin
    > gzip: /var/lib/zbx_agent_upgrade/zabbix_agent-7.0.26-broken-linux.tar.gz: not in gzip format
`),
	GAP(),
	P('실제로는 `>` 줄 앞까지 한 줄이다. `어디서 = 호스트 + 단계`, `무엇이 = 실패 유형`, `왜 = 사유` 로 읽는다. `>` 로 시작하는 줄은 대상 서버의 출력이다.'),
	table(['표시', '뜻'], [
		['INFO', '요청, 시작, 진행'], ['OK', '성공'],
		['WARN', '조사에서 바로 패치할 수 없다고 나온 서버, 자동 중지, 사용자 중지, 작업자 대기'], ['FAIL', '실패']
	], [1, 8]),
	GAP(),
	code(`
grep '\\[FAIL\\]' agentupgrade.log                     # 실패만
grep '호스트=web01 ' agentupgrade.log                 # 서버 한 대의 흐름
grep -o '실패 유형=[^|]*' agentupgrade.log | sort | uniq -c   # 유형별 건수
`)
);

// ── 5 ──
add(
	H1('5. 실패 유형과 조치'),
	P('화면과 로그에도 같은 문구가 나온다.'),
	table(['실패 유형', '조치'], hints, [2, 9])
);

// ── 6 ──
add(
	H1('6. 사용하는 스크립트'),
	P('모두 모듈의 `scripts` 폴더에 있다. 서버마다 실제로 실행한 내용은 전용 표에 저장되어 화면에서 볼 수 있다.'),
	table(['파일', '하는 일', '바꿔도 되나'], [
		['survey_unix.sh, survey_windows.ps1', '조사: 실행 계정, 설치 방식, 실행 파일 위치, 서비스 이름, 내려받기 명령', '그대로 둔다'],
		['check_url_unix.sh, check_url_windows.ps1', '조사: 웹 서버에 접속되는지', '그대로 둔다'],
		['launch_unix.sh, launch_windows.ps1', '패치 스크립트를 대상 서버에 만들고 에이전트와 분리해 실행', '그대로 둔다'],
		['upgrade_unix.sh, upgrade_windows.ps1', '내려받기 → 크기·해시 확인 → 설치 스크립트 실행 → 재기동', '그대로 둔다'],
		['restart_windows.ps1', '재기동 (윈도우)', '그대로 둔다'],
		['install_rpm.sh', '설치 (리눅스, AIX): `rpm -Uvh`. 기존 설정 파일은 그대로 남는다', '환경에 맞게'],
		['install_targz.sh', '설치 (리눅스, AIX, tar.gz / tgz / tar.Z / tar): 새 실행 파일이 이 서버와 지금 설정에서 도는지 시험한 뒤 교체. 옛 파일은 작업 폴더에 `zabbix_agentd.old` 로 남긴다', '환경에 맞게'],
		['install_bff.sh', '설치 (AIX): `installp`. 설정 파일이 바뀌면 되돌린다', '환경에 맞게'],
		['install_msi.ps1', '설치 (윈도우): msi 자동 설치. 설정 파일이 바뀌면 되돌리고, 다른 설치가 진행 중이면 기다린다', '환경에 맞게'],
		['install_zip.ps1', '설치 (윈도우): 새 exe 를 시험한 뒤 교체. 옛 파일은 같은 폴더에 `.old` 로 남긴다', '환경에 맞게'],
		['status_unix.sh, status_windows.ps1', '진행 상태와 로그를 읽는다', '그대로 둔다']
	], [4, 8, 2]),
	H(HeadingLevel.HEADING_2, '6.1 OS 와 설치 방식별 처리', true),
	P('조사에서 설치 방식과 실행 방식을 알아내 맞는 방법을 쓴다. 패키지로 설치한 서버에는 패키지 파일만, 압축으로 설치한 서버에는 압축 파일만 고를 수 있다.'),
	table(['OS', '파일', '재기동'], [
		['리눅스', 'rpm, tar.gz, tgz, tar', 'systemd 서비스 / init 스크립트 / 직접 실행 (종료 후 같은 설정으로 다시 실행)'],
		['AIX', 'rpm, bff, tar.gz, tgz, tar.Z, tar', 'SRC (`stopsrc`, `startsrc`) / init 스크립트 / inittab respawn / 직접 실행'],
		['윈도우', 'msi, zip', '윈도우 서비스 / 서비스 없이 떠 있는 프로세스 (같은 명령으로 다시 실행)']
	], [1.5, 4, 8]),
	B('한 서버에 윈도우 에이전트 서비스가 여러 개면, 이 호스트로 응답한 에이전트만 바꾼다.'),
	B('윈도우 조사가 `명령 시간 초과` 이면 PowerShell 이 느린 것이다. 에이전트 설정의 `Timeout` 을 10 으로 늘린다.'),
	B('Zabbix Agent 2 는 대상이 아니다.'),
	H(HeadingLevel.HEADING_2, '6.2 Zabbix 에 등록된 스크립트 쓰기', true),
	...N(
		'패치 창에서 [기본 설치 스크립트를 Zabbix 에 등록] 을 한 번 누른다. 이름이 `[디무브] 에이전트 업그레이드 -` 로 시작하는 스크립트 다섯 개(rpm, tar.gz, AIX bff, 윈도우 msi, 윈도우 zip)가 등록된다. 이미 있으면 덮어쓰지 않는다.',
		'`경고 → 스크립트` 메뉴에서 내용을 고치거나 새로 만든다. 새로 만들 때는 유형 `스크립트`, 다음 실행 `Zabbix 에이전트` 로 한다. 범위는 `액션 오퍼레이션` 을 권한다 (호스트 메뉴에 나오지 않는다).',
		'스크립트에서 `$FILE`(받은 파일), `$DIR`(작업 폴더), `$BIN`(지금 에이전트 실행 파일), `$CONF`(설정 파일), `$VERSION`(목표 버전)을 쓸 수 있다. 실패하면 0 이 아닌 값으로 끝나게 한다.',
		'패치 창의 설치 스크립트 목록에서 고르고, 한 대로 먼저 시험한다.'
	),
	B('등록된 스크립트는 내용만 가져와 에이전트와 분리해서 실행한다. 그래서 에이전트를 재기동해도 끊기지 않는다.'),
	B('`{HOST.CONN}`, `{$MACRO}` 같은 Zabbix 매크로가 들어 있으면 쓸 수 없다. 목록에 이유가 나온다.'),
	B('첫 줄에 `#!/bin/bash` 를 쓰면 bash 로, 없으면 sh 로 실행한다. 윈도우 서버에서는 PowerShell 로 실행한다.')
);

// ── 7 ──
add(
	H1('7. 설정값'),
	P('`conf/agentupgrade.conf.php`. 고치면 바로 적용된다. 진행 중인 작업은 다음에 작업자가 시작될 때부터 적용된다.'),
	table(['이름', '기본값', '설명'], [
		['patch_dir', '(빈칸)', '패치 파일을 둔 웹 서버 폴더. 꼭 채운다'],
		['patch_url', '(빈칸)', '그 폴더를 대상 서버에서 여는 주소. 꼭 채운다'],
		['upload_max_mb', '200', '화면에서 올릴 수 있는 파일의 최대 크기(MB). 0 이면 올리기를 끈다'],
		['files', '(빈칸)', '처음에 골라져 있을 묶음별 파일. 폴더를 읽을 권한이 없을 때는 파일 목록으로도 쓴다'],
		['target_version', '7.0.26', '파일 이름에 버전이 없을 때의 목표 버전'],
		['install', '6.1 의 표', '스크립트를 고르지 않았을 때 쓸 OS·확장자별 스크립트. 줄을 지우면 자동으로 실행하지 않는다'],
		['check_sudo', 'true', '조사 때 sudo 가 되는지 확인. 보안 로그에 sudo 거부 기록이 남는 것이 싫으면 false'],
		['workers', '3', '동시에 일하는 작업자 수. Zabbix 서버의 `StartTrappers`(기본 5)보다 작게'],
		['ramp, max_pending', '1 → 10 → 50', '묶음별로 동시에 패치하는 수를 늘리는 방법과 전체 최대'],
		['stop_after_fail', '2', '이 수만큼 연속 실패하면 그 묶음을 자동 중지'],
		['verify_timeout', '300초', '이 시간 안에 새 버전으로 답하지 않으면 실패'],
		['log_file, log_max_mb', '/var/log/…, 20MB', '로그 파일 위치와 크기. 넘으면 `.1` 로 옮기고 새로 쓴다']
	], [2.5, 2.5, 8])
);

// ── 8 ──
add(
	H1('8. 확인한 범위와 주의'),
	table(['대상', '확인 결과'], [
		['RHEL 8, 공식 rpm, systemd, root 실행', '5.0.2 → 7.0.26 실제 업그레이드 성공'],
		['압축 설치 리눅스, root 실행', '성공 (컨테이너)'],
		['압축 설치 리눅스, root 아님 (직접 실행 / systemd 서비스)', '성공. systemd 는 서비스에 `Restart=on-failure` 나 `always` 가 있어야 한다'],
		['Zabbix 에 등록한 스크립트, 받을 경로 지정, 스크립트가 직접 재기동', '성공. bash 스크립트와 14KB 긴 스크립트도 확인'],
		['서버 2,000대', '등록 2초, 조사 분당 약 700대 (가짜 호스트, 실제 환경에서는 더 느릴 수 있음)'],
		['로그아웃, Zabbix 서버 중단', '서버를 실패로 기록하지 않고 멈췄다가 이어서 진행'],
		['윈도우', '윈도우 11 에서 가짜 에이전트와 가짜 msiexec 로 zip, msi, 실패 경우를 실행해 봄. 실제 에이전트 파일, 서비스 재시작, 윈도우 서버는 확인 못 함'],
		['AIX', 'ksh 와 가짜 SRC, installp 명령으로 tar.gz, tar.Z, tar, bff 를 실행해 봄. 실제 AIX 서버는 확인 못 함'],
		['RHEL 6 / 7 실물, 프록시 뒤 서버, PSK·인증서 암호화, MySQL', '확인 못 함']
	], [5, 8]),
	GAP(),
	B('윈도우와 AIX 는 실제 서버에서 확인하지 못했다. 종류마다 반드시 한 대로 먼저 시험한다.'),
	B('같은 서버에서 패치 두 개가 동시에 돌지 않는다. 앞선 것이 돌고 있으면 `이미 패치 중` 으로 끝난다.'),
	B('웹 서버(PHP-FPM)를 재시작하면 작업자가 멈춘다. 화면을 다시 열면 이어지고, 10분 넘게 멈춰 있었으면 이어서 할지 물어본다.'),
	B('패치 후 `에이전트 응답 없음` 이면 에이전트가 내려갔을 수 있다. 감시가 끊긴 상태이므로 가장 먼저 처리한다.'),
	B('모듈을 지울 때는 모듈을 끄고 폴더를 지운 뒤 `DROP TABLE agent_upgrade;` 를 실행한다.')
);

const heading = (size, before, after) => ({run: {font: FONT, size, bold: true, color: '1F3864'}, paragraph: {spacing: {before, after}, keepNext: true}});
const doc = new Document({
	title: TITLE, creator: '', features: {updateFields: true},
	styles: {default: {document: {run: {font: FONT, size: 20}}, heading1: heading(32, 0, 160), heading2: heading(24, 220, 100)}},
	numbering: {config: [
		{reference: 'bul', levels: [{level: 0, format: LevelFormat.BULLET, text: '•', alignment: AlignmentType.LEFT, style: {paragraph: {indent: {left: 500, hanging: 260}}}}]},
		{reference: 'num', levels: [{level: 0, format: LevelFormat.DECIMAL, text: '%1.', alignment: AlignmentType.LEFT, style: {paragraph: {indent: {left: 560, hanging: 360}}}}]}
	]},
	sections: [{
		properties: {page: {size: {width: 11906, height: 16838, orientation: PageOrientation.LANDSCAPE}, margin: {top: 900, bottom: 900, left: 1000, right: 1000}}},
		footers: {default: new Footer({children: [new Paragraph({alignment: AlignmentType.CENTER, children: [new TextRun({font: FONT, size: 16, children: [PageNumber.CURRENT, ' / ', PageNumber.TOTAL_PAGES]})]})]})},
		children: body
	}]
});
Packer.toBuffer(doc).then(b => { fs.writeFileSync(process.argv[2], b); console.log(process.argv[2], b.length, hints.length); });
