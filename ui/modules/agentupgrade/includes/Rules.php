<?php declare(strict_types = 0);
/*
 * Zabbix 를 부르지 않는 규칙 모음: OS 판정, 묶음, 파일 목록, 원격 명령 만들기, 출력 판정.
 * 시험: dev/agentupgrade/tests/run.php
 */

namespace Modules\AgentUpgrade\Includes;

class Rules {

	public const OS_LABELS = ['linux' => 'Linux', 'aix' => 'AIX', 'windows' => 'Windows', '' => 'OS 모름'];

	public const FAIL_NO_OS = 'OS 모름';
	public const FAIL_NO_FILE = '파일 선택 안 함';
	public const FAIL_WRONG_FILE = '서버와 맞지 않는 파일';
	public const FAIL_NO_INSTALL = '설치 스크립트 없음';
	public const FAIL_PERM = '권한 없음';
	public const FAIL_NO_CMD = '내려받기 명령 없음';
	public const FAIL_NET = '웹 서버 접속 안 됨';
	public const FAIL_DOWNLOAD = '내려받기 실패';
	public const FAIL_INSTALL = '설치 실패';
	public const FAIL_RESTART = '재기동 실패';
	public const FAIL_REMOTE_OFF = '원격 명령 꺼짐';
	public const FAIL_TIMEOUT = '명령 시간 초과';
	public const FAIL_NO_AGENT = '에이전트 응답 없음';
	public const FAIL_BUSY = '이미 패치 중';
	public const FAIL_VERSION = '버전 불일치';
	public const FAIL_ETC = '기타';

	/** 실패 유형별 조치. 화면과 로그에 같이 보인다. */
	public const HINTS = [
		self::FAIL_NO_OS => '에이전트가 응답하는지 확인하고 다시 조사',
		self::FAIL_NO_FILE => '묶음이나 호스트에서 패치 파일을 고르고 재시도',
		self::FAIL_WRONG_FILE => '서버의 OS, 설치 방식(패키지/압축)에 맞는 파일로 바꾸고 재시도',
		self::FAIL_NO_INSTALL => '패치 창에서 설치 스크립트를 고르고 재시도. 고른 스크립트가 지워졌는지도 확인',
		self::FAIL_PERM => '서버에서 직접 설치하거나, 에이전트 실행 계정/설치 폴더 권한을 바꾼 뒤 다시 조사',
		self::FAIL_NO_CMD => '서버에 curl, wget, perl 중 하나를 설치하거나 직접 설치',
		self::FAIL_NET => '대상 서버 → 웹 서버 방화벽과 설정 파일의 patch_url 확인 후 다시 조사',
		self::FAIL_DOWNLOAD => '출력의 오류 확인. 대상 서버에서 patch_url 이 로그인 없이 열리는지, 받을 경로에 쓸 수 있고 디스크 여유가 있는지 확인',
		self::FAIL_INSTALL => '출력의 오류 확인. 옛 에이전트는 그대로 떠 있음 (스크립트가 직접 재기동하는 경우 제외). 파일이 서버의 OS/CPU 와 맞는지 확인 후 재시도',
		self::FAIL_RESTART => '새 파일은 설치됨. 서버에서 에이전트를 직접 재기동한 뒤 다시 조사',
		self::FAIL_REMOTE_OFF => '에이전트 설정에 EnableRemoteCommands=1 또는 AllowKey=system.run[*] 를 넣고 재기동한 뒤 다시 조사',
		self::FAIL_TIMEOUT => '다시 시도. 계속되면 에이전트 설정의 Timeout 을 10 정도로 늘림',
		self::FAIL_NO_AGENT => '서버와 에이전트가 떠 있는지, 10050 포트가 열렸는지 확인. 패치 후라면 서버에서 에이전트 로그를 보고 직접 기동',
		self::FAIL_BUSY => '몇 분 뒤 다시 조사. 같은 서버가 호스트 두 개로 등록되어 있는지도 확인',
		self::FAIL_VERSION => '옛 에이전트가 아직 떠 있음. 서버에서 재기동하고, 다른 경로에 설치된 에이전트가 있는지 확인',
		self::FAIL_ETC => '사유와 출력 확인'
	];

	// 조사 결과: 어떤 방법으로 패치할 수 있는지
	public const ROUTE_ROOT = 'root';		// 에이전트가 관리자
	public const ROUTE_OWNER = 'owner';		// 관리자는 아니지만 설치 폴더에 쓸 수 있다
	public const ROUTE_SUDO = 'sudo';		// sudo 를 쓰면 되지만 이 모듈은 sudo 를 쓰지 않는다
	public const ROUTE_MANUAL = 'manual';	// 서버에서 사람이 해야 한다

	public const TYPE_LABELS = ['package' => '패키지', 'archive' => '압축', '' => ''];

	/** 패치 순서. 화면에 n/6 으로 보인다. */
	public const STEPS = [1 => '사전 확인', 2 => '시작', 3 => '내려받기', 4 => '설치', 5 => '재기동', 6 => '버전 확인'];

	/** 파일 이름에 허용하는 글자. 이름이 셸 명령에 들어가므로 이 밖의 글자가 있는 파일은 목록에서 뺀다. */
	private const FILE_PATTERN = '/^[A-Za-z0-9_][A-Za-z0-9._+~-]*$/D';

	// ── OS ──────────────────────────────────────────────────────────────────

	/**
	 * @param array $values  [아이템 키 => 값]
	 *
	 * @return array  ['os' => 'linux'|'aix'|'windows'|'', 'version' => '...']
	 */
	public static function detectOs(array $values, array $conf): array {
		foreach ($conf['os_items'] as $item) {
			$value = trim((string) ($values[$item['key']] ?? ''));

			if ($value === '') {
				continue;
			}

			$os = $item['os'];

			if ($os === null && preg_match('/^(linux|aix|windows)\b/i', $value, $match)) {
				$os = strtolower($match[1]);
			}

			if ($os !== null) {
				return ['os' => $os, 'version' => mb_substr($value, 0, 255)];
			}
		}

		return ['os' => '', 'version' => ''];
	}

	public static function groupOf(string $os, string $version, array $conf): string {
		if ($os === '') {
			return self::FAIL_NO_OS;
		}

		foreach ($conf['groups'][$os] ?? [] as $pattern => $group) {
			if (preg_match($pattern, $version)) {
				return $group;
			}
		}

		return self::OS_LABELS[$os].' (기타)';
	}

	/** 화면의 묶음: OS·버전 + 설치 방식. 조사 전이면 설치 방식이 없다. */
	public static function laneOf(string $group, string $type): string {
		return $type === '' ? $group : $group.' · '.self::TYPE_LABELS[$type];
	}

	// ── 패치 파일 ───────────────────────────────────────────────────────────

	/**
	 * 고를 수 있는 파일 목록.
	 *
	 * @return array  ['files' => [이름 => ['name', 'url', 'os', 'path' => 웹 서버 경로|null]], 'warning' => ?string]
	 */
	public static function listFiles(array $conf): array {
		$files = [];
		$warning = null;
		$dir = rtrim((string) $conf['patch_dir'], '/\\');
		$base_url = rtrim((string) $conf['patch_url'], '/');
		$entries = $dir !== '' ? @scandir($dir) : false;

		if ($entries === false) {
			$warning = $dir === ''
				? '설정 파일에 patch_dir 가 비어 있어 files 목록만 씁니다.'
				: '패치 폴더를 읽을 수 없어 설정 파일의 files 목록만 씁니다: '.$dir;
		}

		foreach ($entries ?: [] as $name) {
			if (preg_match(self::FILE_PATTERN, $name) && is_file($dir.'/'.$name)) {
				$files[$name] = ['name' => $name, 'url' => $base_url.'/'.rawurlencode($name),
					'os' => self::fileOs($name, $conf), 'path' => $dir.'/'.$name
				];
			}
		}

		foreach ($conf['files'] as $value) {
			$name = self::baseName((string) $value);

			if (!array_key_exists($name, $files) && preg_match(self::FILE_PATTERN, $name)) {
				$is_url = preg_match('#^https?://#i', (string) $value) === 1;
				$files[$name] = ['name' => $name, 'url' => $is_url ? $value : $base_url.'/'.rawurlencode($name),
					'os' => self::fileOs($name, $conf), 'path' => null
				];
			}
		}

		ksort($files);

		if ($base_url === '') {
			$warning = trim($warning.' 설정 파일에 patch_url 이 비어 있어 대상 서버가 파일을 내려받을 수 없습니다.');
		}

		return ['files' => $files, 'warning' => $warning];
	}

	/** 파일 이름 끝 => 파일 앞부분의 표시 [위치, 바이트]. 올릴 수 있는 종류이기도 하다. bff 는 표시가 여러 가지라 보지 않는다. */
	private const UPLOAD_TYPES = [
		'.tar.gz' => [0, "\x1f\x8b"], '.tgz' => [0, "\x1f\x8b"], '.tar.z' => [0, "\x1f\x9d"], '.tar' => [257, 'ustar'],
		'.rpm' => [0, "\xed\xab\xee\xdb"], '.deb' => [0, '!<arch>'], '.bff' => null,
		'.msi' => [0, "\xd0\xcf\x11\xe0\xa1\xb1\x1a\xe1"], '.zip' => [0, "PK\x03\x04"]
	];

	private static function uploadType(string $name): ?string {
		foreach (array_keys(self::UPLOAD_TYPES) as $type) {
			if (str_ends_with(strtolower($name), $type)) {
				return $type;
			}
		}

		return null;
	}

	/** 이 이름의 파일을 올릴 수 없는 이유. 올릴 수 있으면 null. 웹으로 열리는 폴더라 실행될 수 있는 이름은 받지 않는다. */
	public static function uploadNameProblem(string $name, array $conf): ?string {
		if (!preg_match(self::FILE_PATTERN, $name) || strlen($name) > 200) {
			return '파일 이름에 빈칸, 한글, 괄호 등은 쓸 수 없습니다. 내려받은 원래 이름 그대로 올리세요';
		}

		if (self::uploadType($name) === null) {
			return '올릴 수 있는 파일은 '.implode(', ', array_keys(self::UPLOAD_TYPES)).' 입니다';
		}

		if (preg_match('/\.(php\d?|phtml|phar|pht|phps|cgi|pl|py|sh|asp|aspx|jsp|html?)\./i', $name)) {
			return '이름에 .php 처럼 웹 서버가 실행할 수 있는 확장자가 들어 있습니다';
		}

		if (self::fileOs($name, $conf) === null) {
			return '이름만으로 어느 OS 의 파일인지 알 수 없습니다. 이름에 linux, aix, windows 중 하나를 넣으세요';
		}

		return preg_match('/\d+\.\d+\.\d+/', $name)
			? null
			: '이름에 버전이 없습니다. 7.0.26 처럼 버전을 넣으세요. 패치가 끝났는지 이 버전으로 확인합니다';
	}

	/** 파일 내용이 이름과 맞는지. 확장자만 바뀌었거나 오류 페이지를 저장한 파일을 걸러 낸다. 문제가 없으면 null. */
	public static function uploadContentProblem(string $name, string $path): ?string {
		$type = self::uploadType($name);
		$mark = self::UPLOAD_TYPES[$type] ?? null;

		if ($mark === null || @file_get_contents($path, false, null, $mark[0], strlen($mark[1])) === $mark[1]) {
			return null;
		}

		return '내용이 '.$type.' 파일이 아닙니다. 파일을 다시 내려받아 올리세요';
	}

	private static function baseName(string $value): string {
		return (string) preg_replace('#^.*[/\\\\]#', '', $value);
	}

	/** 묶음의 기본 파일. 자세한 키가 먼저다: 'RHEL 7 · 패키지' → 'RHEL 7' → 'linux'. 설치 방식과 맞지 않으면 건너뛴다. */
	public static function defaultFile(string $os, string $group, string $type, array $conf): string {
		foreach ([self::laneOf($group, $type), $group, $os] as $key) {
			$name = self::baseName((string) ($conf['files'][$key] ?? ''));

			if ($name !== '' && self::fitsType($name, $type, $conf)) {
				return $name;
			}
		}

		return '';
	}

	public static function isPackage(string $name, array $conf): bool {
		return in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), $conf['package_extensions'], true);
	}

	/** 패키지로 설치한 서버에는 패키지 파일만, 압축으로 설치한 서버에는 그 밖의 파일만. */
	public static function fitsType(string $name, string $type, array $conf): bool {
		return $type === '' || self::isPackage($name, $conf) === ($type === 'package');
	}

	public static function fileOs(string $name, array $conf): ?string {
		foreach ($conf['file_os'] as $pattern => $os) {
			if (preg_match($pattern, $name)) {
				return $os;
			}
		}

		return null;
	}

	public static function targetVersion(string $name, array $conf): string {
		return preg_match('/(?<![\d.])(\d+\.\d+\.\d+)(?![\d.]*\d)/', $name, $match) ? $match[1] : $conf['target_version'];
	}

	// ── 패치 설정 (파일, 받을 경로, 스크립트, 재기동) ──────────────────────────

	/**
	 * 받을 경로가 올바른지. 셸 명령에 들어가므로 빈칸과 특수 문자를 받지 않는다.
	 *
	 * @param string $os  모르면 ''
	 */
	public static function validDir(string $dir, string $os = ''): bool {
		$unix = preg_match('#^/[A-Za-z0-9._/@+-]*$#D', $dir) === 1;
		$windows = preg_match('#^[A-Za-z]:\\\\[A-Za-z0-9._\\\\-]*$#D', $dir) === 1;

		return $dir === '' || (strlen($dir) <= 200 && !preg_match('#(^|[/\\\\])\.\.([/\\\\]|$)#', $dir)
			&& ($os === '' ? $unix || $windows : ($os === 'windows' ? $windows : $unix)));
	}

	/** 등록된 스크립트를 쓸 수 없는 이유. 쓸 수 있으면 ''. */
	public static function scriptProblem(string $body): string {
		if (trim($body) === '') {
			return '내용이 비어 있음';
		}

		if (preg_match('/\{(\$[A-Z0-9_.]+(:[^}]*)?|MANUALINPUT|(HOST|EVENT|TRIGGER|INVENTORY|USER|ITEM|ACTION|ALERT|ESC)\.[A-Z0-9_.]+)\}/', $body, $match)) {
			return 'Zabbix 매크로 '.$match[0].' 는 여기서 값으로 바뀌지 않아 쓸 수 없음';
		}

		return preg_match('/^AU_EOF_/m', $body) ? 'AU_EOF_ 로 시작하는 줄은 쓸 수 없음' : '';
	}

	/** 이 OS 와 파일에 쓸 설치 스크립트 이름. 없으면 ''. 긴 확장자(tar.gz)를 먼저 본다. */
	public static function installScript(string $os, string $name, array $conf): string {
		$scripts = $conf['install'][$os] ?? [];
		uksort($scripts, static fn($a, $b) => strlen((string) $b) <=> strlen((string) $a));

		foreach ($scripts as $extension => $script) {
			if (str_ends_with(strtolower($name), '.'.strtolower((string) $extension))) {
				return trim((string) $script);
			}
		}

		return '';
	}

	// ── 스크립트 ────────────────────────────────────────────────────────────

	/** scripts 폴더의 파일 내용. */
	public static function script(string $name): string {
		if (!preg_match('/^[A-Za-z0-9_-]+\.(sh|ps1)$/', $name)) {
			throw new \InvalidArgumentException('스크립트 이름이 올바르지 않습니다: '.$name);
		}

		$text = @file_get_contents(dirname(__DIR__).'/scripts/'.$name);

		if ($text === false) {
			throw new \InvalidArgumentException('스크립트 파일을 읽을 수 없습니다: scripts/'.$name);
		}

		return trim(str_replace("\r", '', $text));
	}

	/**
	 * 스크립트의 {{이름}} 을 값으로 바꾼다.
	 *
	 * @param array $values  작은따옴표 안에 들어갈 값 (따옴표를 이스케이프한다)
	 * @param array $blocks  그대로 넣을 글 (다른 스크립트)
	 */
	private static function render(string $name, array $values, array $blocks = []): string {
		$quote = str_ends_with($name, '.ps1') ? "''" : "'\\''";

		return preg_replace_callback('/\{\{([A-Z0-9_]+)\}\}/', static function (array $match) use ($name, $values, $blocks, $quote) {
			if (array_key_exists($match[1], $blocks)) {
				return $blocks[$match[1]];
			}

			if (!array_key_exists($match[1], $values)) {
				throw new \InvalidArgumentException('scripts/'.$name.' 에 모르는 변수가 있습니다: '.$match[0]);
			}

			return str_replace("'", $quote, (string) $values[$match[1]]);
		}, self::script($name));
	}

	/** 명령을 아이템 키 system.run["..."] 로 감싼다. */
	public static function runKey(string $command): string {
		return 'system.run["'.str_replace('"', '\\"', $command).'"]';
	}

	/** 주석과 빈 줄을 뺀 줄들. */
	private static function codeLines(string $script): array {
		return array_values(array_filter(array_map('trim', explode("\n", $script)),
			static fn($line) => $line !== '' && $line[0] !== '#'
		));
	}

	/**
	 * 우리 스크립트의 한글 주석을 뺀다 (#! 는 남긴다). AIX 의 셸은 서버 언어가 EUC-KR 이면 UTF-8 한글을 잘못 읽을 수 있다.
	 */
	private static function stripComments(string $script): string {
		return implode("\n", preg_grep('/^\s*#(?!!)/', explode("\n", $script), PREG_GREP_INVERT));
	}

	/** 윈도우 명령의 길이 제한 때문에 스크립트를 줄여서 보낸다. */
	private static function pack(string $script): string {
		return base64_encode(gzencode(str_replace("\n", "\r\n", $script)."\r\n", 9));
	}

	/** PowerShell 스크립트를 cmd.exe 가 실행할 한 줄로. 큰따옴표가 있으면 깨지므로 거부한다. */
	private static function powershell(string $script): string {
		$script = implode('; ', self::codeLines($script));

		if (strpbrk($script, '"%') !== false) {
			throw new \InvalidArgumentException('윈도우 스크립트에는 큰따옴표(")와 % 를 쓸 수 없습니다.');
		}

		$command = 'powershell -NoProfile -NonInteractive -ExecutionPolicy Bypass -Command "'.$script.'"';

		if (strlen($command) > 8000) {
			throw new \InvalidArgumentException('윈도우 명령이 너무 깁니다 (cmd.exe 제한 8191자). 설치 스크립트를 줄이세요.');
		}

		return $command;
	}

	public static function surveyCommand(string $os, array $conf): string {
		return $os === 'windows'
			? self::powershell(self::script('survey_windows.ps1'))
			: self::stripComments(self::render('survey_unix.sh', ['CHECK_SUDO' => $conf['check_sudo'] ? 1 : 0]));
	}

	/** 대상 서버에서 패치 파일 주소에 접속되는지 보는 명령. patch_url 이 없으면 null. */
	public static function checkUrlCommand(string $os, array $conf): ?string {
		$url = rtrim((string) $conf['patch_url'], '/').'/';
		$parts = parse_url($url);

		if (!isset($parts['host'])) {
			return null;
		}

		$values = ['URL' => $url, 'HOST' => $parts['host'],
			'PORT' => $parts['port'] ?? (($parts['scheme'] ?? '') === 'https' ? 443 : 80)
		];

		return $os === 'windows'
			? self::powershell(self::render('check_url_windows.ps1', $values))
			: self::stripComments(self::render('check_url_unix.sh', $values));
	}

	/** 작업 폴더. 관리자가 아니면 설정값 대신 에이전트 설치 폴더 안에 만든다. */
	public static function workDir(string $os, string $route, array $survey, array $conf): string {
		return $route === self::ROUTE_OWNER
			? rtrim(dirname($survey['BIN']), '/').'/.zbx_agent_upgrade'
			: $conf['work_dir'][$os];
	}

	/**
	 * 패치 시작 명령. 작업 스크립트를 대상 서버에 만들고 에이전트와 분리해서 띄운 뒤 바로 끝난다.
	 *
	 * @param array $file    ['name', 'url', 'size' => ?int, 'sha256' => ?string]
	 * @param int   $id      이번 실행 번호. status 파일이 이번 것인지 구별한다.
	 * @param array $survey  조사 결과의 AU_ 값
	 * @param array $plan    ['dir' => 받을 경로 ('' 이면 작업 폴더), 'install' => ['name', 'body'], 'restart' => 'auto'|'script']
	 *
	 * @return array  ['command' => 보낼 명령, 'script' => 사람이 볼 내용, 'names' => 쓴 파일 이름]
	 */
	public static function launch(string $os, array $file, int $id, string $dir, string $version, array $survey, array $conf,
			array $plan): array {
		$windows = $os === 'windows';
		$install = $plan['install'];
		$body = trim(str_replace("\r", '', $install['body']));
		$by_script = $plan['restart'] === 'script';
		$restart = trim((string) ($conf['restart'][$os] ?? ''));
		$names = [$windows ? 'upgrade_windows.ps1' : 'upgrade_unix.sh', $install['name']];
		$slash = $windows ? '\\' : '/';
		$dest = $plan['dir'] !== '' ? rtrim($plan['dir'], $slash) : $dir;

		if ($restart !== '' && !$by_script) {
			$names[] = $restart;
		}

		$values = ['ID' => $id, 'DIR' => $dir, 'DEST' => $dest.$slash, 'FILE' => $dest.$slash.$file['name'], 'URL' => $file['url'],
			'VERSION' => $version, 'SIZE' => $file['size'] ?? '', 'SHA256' => $file['sha256'] ?? '',
			'TIMEOUT' => (int) $conf['download_timeout'], 'INSTALLER' => $install['name'],
			'RESTART_BY' => $by_script ? 'script' : 'auto'
		];

		foreach (['BIN', 'CONF', 'PID', 'FG', 'UNIT', 'SYSV', 'SRC', 'CMD'] as $key) {
			$values[$key] = $survey[$key] ?? '';
		}

		if ($windows) {
			$upgrade = self::render($names[0], $values, [
				'RESTART' => $by_script ? '# 설치 스크립트가 재기동까지 한다' : self::script($restart !== '' ? $restart : 'restart_windows.ps1')
			]);
			// 설치 스크립트는 따로 실행되므로 변수를 앞에 적어 준다.
			$head = "\$ErrorActionPreference = 'Stop'\n";

			foreach (['DIR', 'FILE', 'BIN', 'CONF', 'VERSION'] as $key) {
				$head .= '$'.$key." = '".str_replace("'", "''", (string) $values[$key])."'\n";
			}

			return ['names' => $names, 'script' => $upgrade."\n\n# ══ install.ps1 ══\n".$head.$body,
				'command' => self::powershell(self::render('launch_windows.ps1',
					['UPGRADE' => self::pack($upgrade), 'INSTALL' => self::pack($head.$body)] + $values
				))
			];
		}

		$blocks = [
			'UPGRADE' => self::render($names[0], $values),
			'INSTALL' => $body,
			'RESTART' => $restart === '' || $by_script
				? ''
				: "cat > restart.sh <<'AU_EOF_RESTART'\n".self::script($restart)."\nAU_EOF_RESTART"
		];
		$script = self::render('launch_unix.sh', $values, $blocks);
		$blocks['UPGRADE'] = self::stripComments($blocks['UPGRADE']);

		// 스크립트 안에 여러 줄 글(<<)이 있으면 # 줄이 주석이 아닐 수 있어 그대로 둔다.
		if (!str_contains($body, '<<')) {
			$blocks['INSTALL'] = self::stripComments($body);
		}

		// launch_unix.sh 자체의 주석만 뺀다. 다른 스크립트를 넣은 뒤에 빼면 그 안의 줄까지 지운다.
		$command = strtr(self::stripComments(self::render('launch_unix.sh', $values,
			['UPGRADE' => "\x01U", 'INSTALL' => "\x01I", 'RESTART' => "\x01R"]
		)), ["\x01U" => $blocks['UPGRADE'], "\x01I" => $blocks['INSTALL'], "\x01R" => $blocks['RESTART']]);

		return ['names' => $names, 'script' => $script, 'command' => $command];
	}

	/** 진행 상태와 로그 끝부분을 읽는 명령. */
	public static function statusCommand(string $os, string $dir): string {
		return $os === 'windows'
			? self::powershell(self::render('status_windows.ps1', ['DIR' => $dir]))
			: self::render('status_unix.sh', ['DIR' => $dir]);
	}

	// ── 출력 판정 ───────────────────────────────────────────────────────────

	/** @return array  AU_ 로 시작하는 줄 [이름 => 값] */
	public static function markers(string $output): array {
		preg_match_all('/^AU_([A-Z0-9]+)=(.*?)\s*$/m', $output, $matches);

		return array_combine($matches[1], $matches[2]);
	}

	/**
	 * 조사 결과로 패치 방법을 정한다.
	 *
	 * @param array     $m    조사 명령의 AU_ 값
	 * @param bool|null $net  패치 파일 주소에 접속되는지. 확인하지 않았으면 null
	 *
	 * @return array  ['type' => 설치 방식, 'route' => ROUTE_*, 'fail_type' => '', 'reason' => '']
	 */
	public static function judgeSurvey(string $os, array $m, ?bool $net): array {
		$package = ($m['PKG'] ?? '') !== '';
		$result = ['type' => $package ? 'package' : (($m['BIN'] ?? '') !== '' ? 'archive' : ''), 'fail_type' => ''];
		$user = '실행 계정 '.($m['USER'] ?? '?');
		$admin = $os === 'windows' ? ($m['ROOT'] ?? '') === '1' : ($m['UID'] ?? '') === '0';
		$manual = static fn(string $fail_type, string $reason): array
			=> ['route' => self::ROUTE_MANUAL, 'fail_type' => $fail_type, 'reason' => $reason] + $result;

		if (($m['DL'] ?? '') === 'none') {
			return $manual(self::FAIL_NO_CMD, 'curl, wget, perl 이 모두 없음');
		}

		if ($net === false) {
			return $manual(self::FAIL_NET, '이 서버에서 패치 파일 주소(웹 서버)에 접속되지 않음. 방화벽 확인 필요');
		}

		if ($admin) {
			return ['route' => self::ROUTE_ROOT, 'reason' => $user] + $result;
		}

		if ($os === 'windows') {
			return $manual(self::FAIL_PERM, $user.'. 관리자가 아님');
		}

		$service = ($m['UNIT'] ?? '') !== '' ? $m['UNIT'] : ($m['SRC'] ?? '');

		if (!$package && ($m['BIN'] ?? '') !== '' && ($m['WRITE'] ?? '') === '1') {
			// systemd 서비스면 systemctl 을 못 쓰므로, 종료됐을 때 systemd 가 다시 띄워 주는 설정이어야 한다.
			if ($service === ''
					|| in_array($m['RESPAWN'] ?? '', ['always', 'on-failure', 'on-abnormal', 'on-abort'], true)) {
				return ['route' => self::ROUTE_OWNER, 'reason' => $user.'. 설치 폴더에 쓸 수 있어 관리자 권한 없이 가능'] + $result;
			}

			$why = '파일은 바꿀 수 있지만 서비스 '.$service.' 를 재시작할 권한이 없음';
		}
		else {
			$why = $package ? '패키지('.$m['PKG'].')로 설치되어 관리자 권한이 필요함' : '설치 폴더에 쓸 권한이 없음';
		}

		if (($m['SUDO'] ?? '') === '1') {
			return ['route' => self::ROUTE_SUDO, 'fail_type' => self::FAIL_PERM,
				'reason' => $user.'. '.$why.'. 비밀번호 없는 sudo 는 가능'
			] + $result;
		}

		return $manual(self::FAIL_PERM, $user.'. '.$why);
	}

	/** 순차 확대: 이 묶음에서 지금까지 $ok 대 성공했을 때 동시에 패치할 수 있는 수. */
	public static function rampLimit(int $ok, array $conf): int {
		$ramp = $conf['ramp'];
		ksort($ramp);

		foreach ($ramp as $threshold => $limit) {
			if ($ok < $threshold) {
				return min((int) $limit, (int) $conf['max_pending']);
			}
		}

		return (int) $conf['max_pending'];
	}

	/** status 파일의 단계 글자 => 순서 번호 (STEPS). */
	public static function stepOf(string $stage): int {
		return ['QUEUED' => 2, 'DOWNLOADING' => 3, 'FAIL NO_CMD' => 3, 'FAIL DOWNLOAD' => 3, 'INSTALLING' => 4,
			'FAIL INSTALL' => 4, 'RESTARTING' => 5, 'FAIL RESTART' => 5, 'DONE' => 6
		][$stage] ?? 2;
	}

	/**
	 * status 파일 판정.
	 *
	 * @return array  [단계 글자, 실패 유형|null]   이번 실행($id)의 상태가 아니면 ['', null]
	 */
	public static function judgeStatus(string $output, int $id): array {
		$status = self::markers($output)['STATUS'] ?? '';

		if (!preg_match('/^(\d+) (.+)$/', $status, $match) || (int) $match[1] !== $id) {
			return ['', null];
		}

		$fails = ['NO_CMD' => self::FAIL_NO_CMD, 'DOWNLOAD' => self::FAIL_DOWNLOAD, 'INSTALL' => self::FAIL_INSTALL,
			'RESTART' => self::FAIL_RESTART
		];

		if (str_starts_with($match[2], 'FAIL ')) {
			return [$match[2], $fails[substr($match[2], 5)] ?? self::FAIL_ETC];
		}

		return [$match[2], null];
	}

	/** 사유로 보여 줄 출력 끝부분 (AU_ 줄 제외). */
	public static function lastLines(string $output): string {
		$lines = array_filter(array_map('trim', explode("\n", $output)),
			static fn($line) => $line !== '' && !str_starts_with($line, 'AU_')
		);

		return $lines ? mb_strimwidth(implode(' / ', array_slice($lines, -3)), 0, 300, '…') : '출력 없음';
	}

	/** Zabbix 서버나 에이전트가 돌려준 오류 문구의 실패 유형. */
	public static function failType(string $error): string {
		$patterns = [
			'/Unsupported item key|Unknown metric|Remote commands are not enabled/i' => self::FAIL_REMOTE_OFF,
			'/Timeout while executing|Timeout while waiting|Timeout occurred/i' => self::FAIL_TIMEOUT,
			'/Permission denied|Access is denied|Operation not permitted|액세스가 거부/iu' => self::FAIL_PERM,
			'/Get value from agent failed|cannot connect|Connection (refused|reset)|timed out|no route|Received empty response|network error/i'
				=> self::FAIL_NO_AGENT
		];

		foreach ($patterns as $pattern => $type) {
			if (preg_match($pattern, $error)) {
				return $type;
			}
		}

		return self::FAIL_ETC;
	}
}
