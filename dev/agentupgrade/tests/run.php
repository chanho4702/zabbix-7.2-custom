<?php
// 규칙 시험.  docker run --rm -v "C:/zabbix:/z:ro" php:8.2-cli-alpine php /z/dev/agentupgrade/tests/run.php
// 윈도우 명령만 출력: run.php win-survey | win-net | win-launch | win-script
namespace Modules\AgentUpgrade\Includes;

$root = dirname(__DIR__, 3).'/ui/modules/agentupgrade';
require $root.'/includes/Rules.php';
$conf = require $root.'/conf/agentupgrade.conf.php';

$msi = ['name' => 'zabbix_agent-7.0.26-windows-amd64-openssl.msi', 'url' => 'http://10.1.1.10/p/zabbix_agent-7.0.26-windows-amd64-openssl.msi', 'size' => 5, 'sha256' => null];
$win = $conf;
$win['install']['windows']['msi'] = 'install_msi.ps1';
$win['patch_url'] = 'http://127.0.0.1:18971/agentpatch';
$service = ['UNIT' => 'Zabbix Agent', 'BIN' => 'C:\\Program Files\\Zabbix Agent\\zabbix_agentd.exe'];
$launch = fn(array $c) => Rules::launch('windows', $msi, 7, $c['work_dir']['windows'], '7.0.26', $service, $c,
	['dir' => '', 'install' => ['name' => 'install_msi.ps1', 'body' => Rules::script('install_msi.ps1')], 'restart' => 'auto']
);

switch ($argv[1] ?? '') {
	case 'win-survey': echo Rules::surveyCommand('windows', $win); exit;
	case 'win-net': echo Rules::checkUrlCommand('windows', $win); exit;
	case 'win-launch': echo $launch($win)['command']; exit;
	case 'win-script': echo $launch($win)['script']; exit;
	// 임의의 값으로 시작 명령 만들기: run.php launch <os> <파일 이름> <url> <작업 폴더> '<조사 결과 JSON>' [받을 경로]
	case 'launch':
		[, , $os, $name, $url, $dir, $survey] = $argv;
		echo Rules::launch($os, ['name' => $name, 'url' => $url, 'size' => null, 'sha256' => null], 7, $dir, '7.0.26', json_decode($survey, true), $conf,
			['dir' => $argv[7] ?? '', 'install' => ['name' => 'x', 'body' => Rules::script(Rules::installScript($os, $name, $conf))], 'restart' => 'auto']
		)['command'];
		exit;
	case 'survey': echo Rules::surveyCommand($argv[2], $conf); exit;
}

$n = 0; $bad = 0;
function eq($got, $want, string $name): void {
	global $n, $bad;
	$n++;
	if ($got !== $want) { $bad++; echo "FAIL $name\n  got  ".var_export($got, true)."\n  want ".var_export($want, true)."\n"; }
}

$L = 'system.run[/zabbix/script/OS_VERSION_LINUX.sh,]';
foreach ([
	[[$L => 'Red Hat Enterprise Linux Server release 7.9 (Maipo)', 'system.uname' => 'Linux x 3.10'], 'linux', 'RHEL 7'],
	[[$L => 'CentOS release 6.10 (Final)'], 'linux', 'RHEL 6'],
	[[$L => 'Red Hat Enterprise Linux release 8.8 (Ootpa)'], 'linux', 'RHEL 8'],
	[[$L => 'Rocky Linux release 9.7 (Blue Onyx)'], 'linux', 'RHEL 9'],
	[['system.uname' => 'Linux db1 3.10.0-1160.el7.x86_64 #1 SMP x86_64'], 'linux', 'RHEL 7'],
	[[$L => 'SUSE Linux Enterprise Server 15 SP4'], 'linux', 'Linux (기타)'],
	[['system.uname' => 'Windows WIN01 6.3.9600 Microsoft Windows Server 2012 R2 Standard x64'], 'windows', 'Windows 2012'],
	[['system.run[/zabbix/script/OS_VER.sh]' => '7100-05-03-1846'], 'aix', 'AIX 7.1'],
	[['system.run[/zabbix/script/OS_VER.sh]' => '7.2.0.0'], 'aix', 'AIX 7.2'],
	[['system.uname' => 'AIX host 2 7 00F84C0C4C00'], 'aix', 'AIX (기타)'],
	[[$L => ''], '', 'OS 모름'],
	[[], '', 'OS 모름']
] as [$values, $os, $group]) {
	$info = Rules::detectOs($values, $conf);
	eq($info['os'], $os, 'os '.json_encode($values));
	eq(Rules::groupOf($info['os'], $info['version'], $conf), $group, 'group '.json_encode($values));
}

eq(Rules::fileOs('zabbix-agent-7.0.26-release1.el7.x86_64.rpm', $conf), 'linux', 'rpm');
eq(Rules::fileOs('zabbix_agent-7.0.26-aix-7.1-powerpc.tar.gz', $conf), 'aix', 'aix tar');
eq(Rules::fileOs($msi['name'], $conf), 'windows', 'msi');
eq(Rules::fileOs('agent.tar.gz', $conf), null, 'unknown os file');
eq(Rules::targetVersion('zabbix-agent-7.0.26-release1.el7.x86_64.rpm', $conf), '7.0.26', 'version');
eq(Rules::targetVersion('zabbix-agent-7.0.10-1.rpm', $conf), '7.0.10', 'version from name');
eq(Rules::targetVersion('agent.tar.gz', $conf), '7.0.26', 'default version');
eq(Rules::installScript('linux', 'a.rpm', $conf), 'install_rpm.sh', 'rpm script');
eq(Rules::installScript('aix', 'a.tar.Z', $conf), 'install_targz.sh', 'aix tar.Z');
eq(Rules::installScript('windows', 'a.exe', $conf), '', 'no script for exe');
eq(Rules::installScript('linux', 'a.tar.gz', ['install' => ['linux' => ['gz' => 'bad', 'tar.gz' => 'good']]]), 'good', 'longest extension');
eq(Rules::fitsType('a.rpm', 'package', $conf), true, 'rpm on package host');
eq(Rules::fitsType('a.rpm', 'archive', $conf), false, 'rpm on archive host');
eq(Rules::fitsType('a.tar.gz', 'package', $conf), false, 'tar on package host');
eq(Rules::fitsType('a.rpm', '', $conf), true, 'unknown type allows all');

$dir = sys_get_temp_dir().'/aup'; @mkdir($dir); touch($dir.'/b.rpm'); touch($dir.'/a;rm -rf.rpm'); touch($dir.'/.hidden');
$c = ['patch_dir' => $dir, 'patch_url' => 'http://w/p/', 'files' => ['RHEL 7' => '/x/y/c.rpm', 'linux' => 'https://o/d.rpm', 'windows' => 'D:\\p\\e.msi']] + $conf;
$list = Rules::listFiles($c);
eq(array_map('strval', array_keys($list['files'])), ['b.rpm', 'c.rpm', 'd.rpm', 'e.msi'], 'file list, unsafe names dropped');
eq($list['warning'], null, 'no warning');
eq($list['files']['c.rpm']['url'], 'http://w/p/c.rpm', 'path → url');
eq($list['files']['d.rpm']['url'], 'https://o/d.rpm', 'full url kept');
eq(Rules::defaultFile('linux', 'RHEL 7', '', $c), 'c.rpm', 'group default first');
eq(Rules::defaultFile('linux', 'RHEL 8', 'package', $c), 'd.rpm', 'os default');
$list = Rules::listFiles(['patch_dir' => '/nope'] + $c);
eq(array_keys($list['files']), ['c.rpm', 'd.rpm', 'e.msi'], 'unreadable dir → conf files');
eq(str_contains((string) $list['warning'], '/nope'), true, 'unreadable dir warning');

eq(Rules::defaultFile('linux', 'RHEL 7', 'archive', $c), '', 'default file must fit install type');
eq(Rules::runKey('echo "a\\"b"'), 'system.run["echo \\"a\\\\"b\\""]', 'key quoting');

// 조사 판정
$m = ['USER' => 'zabbix', 'UID' => '1997', 'BIN' => '/zabbix/sbin/zabbix_agentd', 'PKG' => '', 'WRITE' => '0', 'UNIT' => '', 'DL' => 'curl', 'SUDO' => '0'];
foreach ([
	['root', ['UID' => '0'], null, 'root', 'archive', ''],
	['root rpm', ['UID' => '0', 'PKG' => 'zabbix-agent'], true, 'root', 'package', ''],
	['owner', ['WRITE' => '1'], null, 'owner', 'archive', ''],
	['owner, systemd restarts', ['WRITE' => '1', 'UNIT' => 'z', 'RESPAWN' => 'on-failure'], null, 'owner', 'archive', ''],
	['owner, systemd does not restart', ['WRITE' => '1', 'UNIT' => 'z', 'RESPAWN' => 'no'], null, 'manual', 'archive', '권한 없음'],
	['not writable', [], null, 'manual', 'archive', '권한 없음'],
	['sudo', ['SUDO' => '1'], null, 'sudo', 'archive', '권한 없음'],
	['rpm, not root', ['PKG' => 'zabbix-agent', 'WRITE' => '1'], null, 'manual', 'package', '권한 없음'],
	['no binary path', ['BIN' => '', 'WRITE' => '1'], null, 'manual', '', '권한 없음'],
	['no download command', ['UID' => '0', 'DL' => 'none'], null, 'manual', 'archive', '내려받기 명령 없음'],
	['no network', ['UID' => '0'], false, 'manual', 'archive', '웹 서버 접속 안 됨']
] as [$name, $change, $net, $route, $type, $fail]) {
	$r = Rules::judgeSurvey('linux', $change + $m, $net);
	eq([$r['route'], $r['type'], $r['fail_type']], [$route, $type, $fail], 'survey '.$name);
}
eq(Rules::judgeSurvey('windows', ['ROOT' => '1', 'DL' => 'powershell'], null)['route'], 'root', 'windows admin');
eq(Rules::judgeSurvey('windows', ['ROOT' => '0', 'DL' => 'powershell'], null)['route'], 'manual', 'windows not admin');

// 순차 확대
eq(array_map(fn($ok) => Rules::rampLimit($ok, $conf), [0, 1, 9, 10, 500]), [1, 10, 10, 50, 50], 'ramp');
eq(Rules::rampLimit(5, ['ramp' => [1 => 1, 10 => 10], 'max_pending' => 3]), 3, 'ramp never above max_pending');

// 유닉스 시작 명령
$file = ['name' => 'a.tar.gz', 'url' => "http://w/a'b.tar.gz", 'size' => 5, 'sha256' => 'ab'];
$l = Rules::launch('linux', $file, 9, '/w', '7.0.26', ['BIN' => "/z/it's; rm -rf /", 'PID' => '12'] + $m, $conf,
	['dir' => '', 'install' => ['name' => 'install_targz.sh', 'body' => Rules::script('install_targz.sh')], 'restart' => 'auto']
);
eq(str_contains($l['command'], "BIN='/z/it'\\''s; rm -rf /'"), true, 'values from target are quoted');
eq(preg_match('/\{\{[A-Z0-9_]+\}\}/', $l['command']), 0, 'no placeholder left');
eq($l['names'], ['upgrade_unix.sh', 'install_targz.sh'], 'script names');
eq(str_contains($l['command'], 'restart.sh <<'), false, 'automatic restart by default');
eq(Rules::workDir('linux', 'owner', $m, $conf), '/zabbix/sbin/.zbx_agent_upgrade', 'owner work dir');
eq(Rules::workDir('linux', 'root', $m, $conf), '/var/lib/zbx_agent_upgrade', 'root work dir');
file_put_contents('/tmp/l.sh', $l['command']); exec('sh -n /tmp/l.sh 2>&1', $o, $code); eq($code, 0, 'launch syntax '.implode($o));
foreach ((new \ReflectionClass(Rules::class))->getConstants() as $name => $value) {
	if (str_starts_with($name, 'FAIL_')) { eq(array_key_exists($value, Rules::HINTS), true, 'hint for '.$name); }
}

eq(Rules::judgeStatus("AU_STATUS=7 DONE\nlog", 7), ['DONE', null], 'done');
eq(Rules::judgeStatus("AU_STATUS=6 DONE", 7), ['', null], 'stale status ignored');
eq(Rules::judgeStatus("AU_STATUS=7 FAIL DOWNLOAD", 7), ['FAIL DOWNLOAD', '내려받기 실패'], 'download fail');
eq(Rules::judgeStatus("AU_STATUS=7 FAIL INSTALL\r\nx", 7)[1], '설치 실패', 'install fail, CRLF');
eq(Rules::failType('Unsupported item key.'), '원격 명령 꺼짐', 'remote off');
eq(Rules::failType('Timeout while executing a shell script.'), '명령 시간 초과', 'timeout');
eq(Rules::failType('Get value from agent failed: cannot connect to [[a]:10050]: [111] Connection refused'), '에이전트 응답 없음', 'agent down');

eq(strlen($launch($win)['command']) < 8000, true, 'windows launch length');
eq(Rules::lastLines("AU_STATUS=1 FAIL INSTALL\na\n\nb"), 'a / b', 'last lines');
foreach (['../x.sh', 'x', 'a b.sh'] as $name) {
	try { Rules::script($name); $r = 'ok'; } catch (\InvalidArgumentException $e) { $r = 'refused'; }
	eq($r, 'refused', 'script name '.$name);
}

// 받을 경로, 등록된 스크립트, 재기동 방식
foreach (['' => true, '/zabbix/patch' => true, '/a b' => false, '/a/../etc' => false, '/a;id' => false, "/a\n" => false, 'zabbix' => false,
		'C:\\zabbix\\patch' => true, 'C:\\..\\x' => false, 'C:/x' => false] as $dir => $want) {
	eq(Rules::validDir((string) $dir), $want, 'dir '.json_encode($dir));
}
eq(Rules::validDir('/zabbix', 'windows'), false, 'unix dir on windows');
eq(Rules::validDir('C:\\zabbix', 'linux'), false, 'windows dir on linux');
foreach (["echo \${FILE} \$(id) { x; }" => true, 'ping {HOST.CONN}' => false, 'x {$PATH.A}' => false, " \n" => false, "a\nAU_EOF_INSTALL" => false] as $body => $want) {
	eq(Rules::scriptProblem($body) === '', $want, 'script '.json_encode($body));
}
$l = Rules::launch('linux', $file, 9, '/w', '7.0.26', $m, $conf,
	['dir' => '/zabbix/patch/', 'install' => ['name' => '내 스크립트', 'body' => "#!/bin/bash\r\necho \"hi\"\r\n"], 'restart' => 'script']
);
eq(str_contains($l['command'], "FILE='/zabbix/patch/".$file['name']."'"), true, 'file goes to chosen dir');
eq(str_contains($l['command'], "#!/bin/bash\necho \"hi\"\nAU_EOF_INSTALL"), true, 'registered body, no CR');
eq(str_contains($l['command'], "if [ 'script' = script ]"), true, 'restart by script');

// 올리기: 이름과 내용 검사
foreach (['zabbix-agent-7.0.26-release1.el8.x86_64.rpm' => true, 'zabbix_agent-7.0.26-aix-7.1-powerpc.tar.gz' => true, 'zabbix_agent-7.0.26-windows-amd64-openssl.zip' => true,
		'zabbix_agent-7.0.26-linux.php' => false, 'x.php.7.0.26-linux.tar.gz' => false, 'a (1)-7.0.26.rpm' => false, '../a-7.0.26.rpm' => false, '.a-7.0.26.rpm' => false,
		"a-7.0.26.rpm\n" => false, 'agent-7.0.26.tar.gz' => false, 'zabbix-agent.rpm' => false, 'a-7.0.26-linux.sh' => false] as $name => $want) {
	eq(Rules::uploadNameProblem($name, $conf) === null, $want, 'upload name '.json_encode($name));
}
require $root.'/includes/Uploads.php';
$dir = sys_get_temp_dir().'/up'.getmypid(); mkdir($dir);
$up = new Uploads(['patch_dir' => $dir, 'upload_max_mb' => 1] + $conf);
$send = function (string $name, string $data, bool $over = false, int $cut = 4) use ($up) {
	$key = bin2hex(random_bytes(16)); $tmp = tempnam('/tmp', 'c');
	for ($o = 0; $o < strlen($data); $o += $cut) {
		file_put_contents($tmp, substr($data, $o, $cut));
		$r = $up->receive($name, $key, $o, strlen($data), $over, $tmp);
		if (isset($r['error'])) { break; }
	}
	return $r;
};
$rpm = 'zabbix-agent-7.0.26-1.el7.x86_64.rpm'; $good = "\xed\xab\xee\xdb0123456789";
eq($send($rpm, $good)['sha256'] ?? null, hash('sha256', $good), 'upload ok');
eq(file_get_contents("$dir/$rpm"), $good, 'content joined');
eq(isset($send($rpm, $good.'x')['error']), true, 'no silent overwrite');
eq(isset($send($rpm, $good.'x', true)['done']), true, 'overwrite when asked');
eq(isset($send('zabbix-agent-7.0.26-2.el7.x86_64.rpm', '<html>login</html>')['error']), true, 'wrong content');
eq(isset($send('zabbix-agent-7.0.26-3.el7.x86_64.rpm', $good.str_repeat('x', 1048576), false, 600000)['error']), true, 'too big');
$tmp = tempnam('/tmp', 'c'); file_put_contents($tmp, 'abcd');
eq(isset($up->receive('zabbix-agent-7.0.26-4.el7.x86_64.rpm', str_repeat('a', 32), 4, 8, false, $tmp)['error']), true, 'chunk without start');
eq(isset($up->receive('zabbix-agent-7.0.26-4.el7.x86_64.rpm', '../../x', 0, 8, false, $tmp)['error']), true, 'bad key');
eq(array_values(array_diff(scandir($dir), ['.', '..'])), [$rpm], 'no leftovers');
eq($up->delete('../x') !== null, true, 'delete outside'); eq($up->delete($rpm), null, 'delete'); eq(file_exists("$dir/$rpm"), false, 'deleted');

echo $bad ? "$bad / $n FAILED\n" : "OK $n\n";
exit($bad ? 1 : 0);
