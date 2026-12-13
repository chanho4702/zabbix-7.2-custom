<?php declare(strict_types = 0);
/*
 * 대상 불러오기, 조사, 패치 시작, 결과 확인, 그리고 이것들을 대기열에서 꺼내 실행하는 작업자.
 *
 * 원격 명령은 Zabbix 서버의 "아이템 테스트" 요청(item.test)으로 보낸다. 아이템 설정 화면의 [테스트] 버튼과 같은 요청이다.
 * 호스트마다 아이템을 만들지 않아도 되고, 조사처럼 짧은 명령의 결과를 바로 받을 수 있다.
 */

namespace Modules\AgentUpgrade\Includes;

use API;
use CMacrosResolverHelper;
use CSessionHelper;
use CSettingsHelper;
use CWebUser;
use CZabbixServer;

class UpgradeService {

	private array $conf;
	private Repository $repository;
	private Log $log;

	public function __construct() {
		$this->conf = require dirname(__DIR__).'/conf/agentupgrade.conf.php';
		$this->repository = new Repository($this->conf);
		$this->log = new Log($this->conf);
	}

	public function conf(): array {
		return $this->conf;
	}

	public function repository(): Repository {
		return $this->repository;
	}

	public function log(): Log {
		return $this->log;
	}

	// ── 대상 ────────────────────────────────────────────────────────────────

	/**
	 * 사용 중인 호스트와 OS, 에이전트 버전, 마지막 조사/패치 결과.
	 *
	 * @param array $hostids  비우면 전체
	 *
	 * @return array  [hostid => 화면(JS)에 주는 모양]
	 */
	public function loadTargets(array $hostids = []): array {
		$options = [
			'output' => ['hostid', 'host', 'name'],
			'selectInterfaces' => ['type', 'main', 'useip', 'ip', 'dns'],
			'selectHostGroups' => ['name'],
			'filter' => ['status' => HOST_STATUS_MONITORED],
			'editable' => true,
			'preservekeys' => true
		];

		if ($hostids) {
			$options['hostids'] = $hostids;
		}

		$hosts = API::Host()->get($options);
		$values = $this->itemValues(array_keys($hosts));
		$latest = $this->repository->latest(array_keys($hosts));
		$targets = [];

		foreach ($hosts as $hostid => $host) {
			$state = $this->state($latest[$hostid] ?? []);
			$info = Rules::detectOs($values[$hostid] ?? [], $this->conf);

			// 아이템 값이 없으면 마지막 실행 때 확인한 OS 를 쓴다.
			if ($info['os'] !== '') {
				$state['os'] = $info['os'];
				$state['os_version'] = $info['version'];
				$state['group'] = Rules::laneOf(Rules::groupOf($info['os'], $info['version'], $this->conf), $state['type'] ?? '');
			}

			$target = $state + ['os' => '', 'os_version' => '', 'group' => Rules::FAIL_NO_OS, 'type' => '', 'route' => '',
				'agent_version' => trim((string) ($values[$hostid]['agent.version'] ?? '')), 'survey' => null, 'run' => null,
				'plan' => null
			];

			$targets[$hostid] = ['hostid' => (string) $hostid, 'host' => $host['host'], 'name' => $host['name'],
				'address' => self::agentAddress($host['interfaces']), 'hostgroups' => array_column($host['hostgroups'], 'name')
			] + $target;
		}

		uasort($targets, static fn($a, $b) => [$a['os'] === '', $a['os'], $a['group']] <=> [$b['os'] === '', $b['os'], $b['group']]
			?: strnatcasecmp($a['name'], $b['name'])
		);

		return $targets;
	}

	private static function agentAddress(array $interfaces): string {
		foreach ($interfaces as $interface) {
			if ($interface['type'] == INTERFACE_TYPE_AGENT && $interface['main'] == INTERFACE_PRIMARY) {
				return $interface['useip'] == INTERFACE_USE_IP ? $interface['ip'] : $interface['dns'];
			}
		}

		return '';
	}

	/** $since 이후에 바뀐 호스트의 새 상태. */
	public function changes(int $since): array {
		$states = [];

		foreach ($this->repository->latest($this->repository->changedHosts($since)) as $hostid => $rows) {
			$states[] = ['hostid' => (string) $hostid] + $this->state($rows);
		}

		return $states;
	}

	/** 표의 줄에서 알 수 있는 값만. 모르는 값은 넣지 않는다. */
	private function state(array $rows): array {
		$state = [];
		$versions = [];

		foreach (['survey', 'upgrade'] as $kind) {
			$row = $rows[$kind] ?? null;

			if ($row === null) {
				continue;
			}

			$state[$kind === 'survey' ? 'survey' : 'run'] = self::rowToBrowser($row);

			if ($row['version_now'] !== '') {
				$versions[(int) $row['updated']] = $row['version_now'];
			}

			if ($row['os'] !== '') {
				$state['os'] = $row['os'];
				$state['os_version'] = $row['os_version'];
				$state['group'] = $row['os_group'];
			}
		}

		// 실행 결과의 버전이 아이템 값보다 새로울 수 있다 (아이템은 보통 1시간마다 수집).
		if ($versions) {
			ksort($versions);
			$state['agent_version'] = end($versions);
		}

		if (isset($rows['file'])) {
			$state['plan'] = $rows['file']['file'] !== '' ? self::planToBrowser($rows['file']) : null;
		}

		// 설치 방식과 패치 방법은 가장 최근에 확인한 것. 패치할 때도 시작 전에 다시 조사한다.
		$known = array_filter($rows, static fn($row) => $row['route'] !== '');
		usort($known, static fn($a, $b) => (int) $a['id'] <=> (int) $b['id']);

		if ($known) {
			$state['type'] = end($known)['install_type'];
			$state['route'] = end($known)['route'];
		}

		if (isset($state['group'])) {
			$state['group'] = Rules::laneOf($state['group'], $state['type'] ?? '');
		}

		return $state;
	}

	public static function rowToBrowser(array $row): array {
		return [
			'id' => (int) $row['id'],
			'kind' => $row['kind'],
			'status' => $row['status'],
			'step' => (int) $row['step'],
			'file' => $row['file'],
			'dir' => $row['dest_dir'],
			'version_from' => $row['version_from'],
			'version_to' => $row['version_to'],
			'version_now' => $row['version_now'],
			'fail_type' => $row['fail_type'],
			'reason' => $row['reason'],
			'script_name' => $row['script_name'],
			'username' => $row['username'],
			'time' => date('Y-m-d H:i:s', (int) $row['clock']),
			'updated' => date('Y-m-d H:i:s', (int) $row['updated'])
		] + array_intersect_key($row, ['output' => 1, 'script' => 1]);
	}

	/** @return array [hostid => [아이템 키 => 마지막 값]] */
	private function itemValues(array $hostids): array {
		$values = [];

		if ($hostids) {
			$items = API::Item()->get([
				'output' => ['hostid', 'key_', 'lastvalue'],
				'hostids' => $hostids,
				'filter' => ['key_' => array_merge(array_column($this->conf['os_items'], 'key'), ['agent.version'])],
				'webitems' => false
			]);

			foreach ($items as $item) {
				$values[$item['hostid']][$item['key_']] = $item['lastvalue'];
			}
		}

		return $values;
	}

	private function getHost(string $hostid): ?array {
		$hosts = API::Host()->get([
			'output' => ['hostid', 'host', 'name', 'monitored_by', 'proxyid', 'assigned_proxyid', 'tls_connect',
				'tls_issuer', 'tls_subject', 'tls_psk_identity', 'tls_psk'
			],
			'selectInterfaces' => ['type', 'main', 'useip', 'ip', 'dns', 'port'],
			'hostids' => $hostid,
			'filter' => ['status' => HOST_STATUS_MONITORED],
			'editable' => true
		]);

		if (!$hosts) {
			return null;
		}

		// 주소나 포트에 매크로({$AGENT_PORT} 등)를 쓴 호스트
		$hosts[0]['interfaces'] = array_values(CMacrosResolverHelper::resolveHostInterfaces(
			array_map(static fn($interface) => $interface + ['hostid' => $hostid], $hosts[0]['interfaces'])
		));

		return $hosts[0];
	}

	// ── 원격 실행 ───────────────────────────────────────────────────────────

	/**
	 * 에이전트에서 아이템 키 하나를 바로 실행한다. 프록시와 암호화 설정은 호스트 설정을 따른다.
	 *
	 * @return array  [성공 여부, 값 또는 오류 문구]
	 *
	 * @throws WorkerPause  이 호스트가 아니라 Zabbix 서버나 로그인에 문제가 있을 때
	 */
	private function runItem(array $host, string $key): array {
		global $ZBX_SERVER, $ZBX_SERVER_PORT;

		$interface = null;

		foreach ($host['interfaces'] as $candidate) {
			if ($candidate['type'] == INTERFACE_TYPE_AGENT && $candidate['main'] == INTERFACE_PRIMARY) {
				$interface = $candidate;
			}
		}

		if ($interface === null) {
			return [false, '호스트에 에이전트 인터페이스가 없음'];
		}

		$data_host = [
			'interface' => [
				'address' => $interface['useip'] == INTERFACE_USE_IP ? $interface['ip'] : $interface['dns'],
				'port' => $interface['port']
			],
			'tls_connect' => (int) $host['tls_connect']
		];

		foreach (['tls_issuer', 'tls_subject', 'tls_psk_identity', 'tls_psk'] as $field) {
			if (($host[$field] ?? '') !== '') {
				$data_host[$field] = $host[$field];
			}
		}

		$proxyid = $host['monitored_by'] == ZBX_MONITORED_BY_PROXY_GROUP ? $host['assigned_proxyid'] : $host['proxyid'];

		if ($proxyid != 0) {
			$data_host['proxyid'] = $proxyid;
		}

		$timeout = (int) $this->conf['command_timeout'];
		$server = new CZabbixServer($ZBX_SERVER, $ZBX_SERVER_PORT,
			\timeUnitToSeconds(CSettingsHelper::get(CSettingsHelper::CONNECT_TIMEOUT)), $timeout + 15, ZBX_SOCKET_BYTES_LIMIT
		);
		$result = $server->testItem([
			'options' => ['single' => true, 'state' => 0],
			'item' => ['value_type' => ITEM_VALUE_TYPE_TEXT, 'type' => ITEM_TYPE_ZABBIX, 'key' => $key,
				'timeout' => $timeout.'s'
			],
			'host' => $data_host
		], CSessionHelper::getId());

		if ($result === false) {
			$error = (string) $server->getError();

			// 로그아웃하면 Zabbix 서버가 이 세션의 요청을 거부한다. 호스트의 실패로 기록하지 않는다.
			if (stripos($error, 'Permission denied') !== false) {
				throw new WorkerPause('로그인이 끝나 멈춤', true);
			}

			$socket = @fsockopen($ZBX_SERVER, (int) $ZBX_SERVER_PORT, $code, $message, 3);

			if ($socket === false) {
				throw new WorkerPause('Zabbix 서버에 접속할 수 없어 기다리는 중');
			}

			fclose($socket);

			return [false, $error];
		}

		$error = (string) ($result['item']['error'] ?? $result['error'] ?? '');

		if ($error !== '') {
			return [false, $error];
		}

		return [true, trim((string) ($result['item']['result'] ?? ''))];
	}

	// ── 대기열에 넣기 ───────────────────────────────────────────────────────

	/**
	 * @param string $kind  survey / upgrade
	 * @param array  $runs  [['hostids' => [...], 'file', 'dir', 'script', 'restart']]  (survey 면 hostids 만 쓴다)
	 *
	 * @return array  ['queued' => 넣은 수] 또는 ['error' => ...]
	 */
	public function enqueue(string $kind, array $runs): array {
		$plans = [];

		foreach ($runs as $run) {
			$error = $kind === 'upgrade' ? $this->planProblem($run) : null;

			if ($error !== null) {
				return ['error' => $error];
			}

			$plans += array_fill_keys($run['hostids'], $kind === 'upgrade' ? self::planColumns($run) : ['file' => '']);
		}

		$rows = [];
		$batch = time();

		// 화면에 보이는 순서(묶음, 이름)대로 넣는다. 이 순서대로 실행된다.
		foreach ($this->loadTargets(array_keys($plans)) as $hostid => $target) {
			$plan = $plans[$hostid];
			$rows[] = [
				'kind' => $kind,
				'batch' => $batch,
				'lane' => $target['group'],
				'hostid' => $hostid,
				'host' => $target['host'],
				'name' => $target['name'],
				'os' => $target['os'],
				'os_version' => $target['os_version'],
				'os_group' => Rules::groupOf($target['os'], $target['os_version'], $this->conf),
				'version_to' => $plan['file'] !== '' ? Rules::targetVersion($plan['file'], $this->conf) : '',
				'reason' => '대기 중',
				'userid' => CWebUser::$data['userid'],
				'username' => CWebUser::$data['username']
			] + $plan;
		}

		$n = $this->repository->enqueue($rows);
		$this->log->write($n === null ? 'FAIL' : 'INFO', $kind === 'survey' ? '조사 요청' : '패치 요청', [
			'대수' => $n, '사용자' => CWebUser::$data['username'], '사유' => $n === null ? '대기열에 저장하지 못함' : ''
		]);

		return $n === null ? ['error' => '대기열에 저장하지 못했습니다. DB 오류를 확인하세요.'] : ['queued' => $n];
	}

	// ── 패치 설정 (파일, 받을 경로, 스크립트, 재기동) ────────────────────────

	/** 저장하거나 실행하기 전의 입력값 검사. 문제가 없으면 null. */
	private function planProblem(array $plan): ?string {
		if ($plan['file'] !== '' && !array_key_exists($plan['file'], Rules::listFiles($this->conf)['files'])) {
			return '패치 파일 목록에 없는 파일입니다: '.$plan['file'];
		}

		if (!Rules::validDir($plan['dir'])) {
			return '받을 경로가 올바르지 않습니다. /zabbix/patch 나 C:\\zabbix\\patch 처럼 빈칸 없이 전체 경로로 쓰세요: '.$plan['dir'];
		}

		return $plan['script'] === '' || in_array($plan['script'], array_column(Scripts::all(), 'ref'), true)
			? null
			: '고른 스크립트가 없습니다. 화면을 새로 고치세요: '.$plan['script'];
	}

	private static function planColumns(array $plan): array {
		return ['file' => $plan['file'], 'dest_dir' => $plan['dir'], 'script_ref' => $plan['script'],
			'restart_by' => $plan['restart']
		];
	}

	private static function planToBrowser(array $row): array {
		return ['file' => $row['file'], 'dir' => $row['dest_dir'], 'script' => $row['script_ref'],
			'restart' => $row['restart_by'] === 'script' ? 'script' : 'auto'
		];
	}

	/** 묶음별 패치 설정. @return array [묶음 => 설정] */
	public function groupPlans(): array {
		return array_map([self::class, 'planToBrowser'], $this->repository->groupPlans());
	}

	/**
	 * 패치 설정을 저장한다. 호스트별 설정이 묶음별 설정보다 먼저다.
	 *
	 * @param array $plans  [['group' => 묶음 또는 '', 'hostids' => [...], 'file', 'dir', 'script', 'restart']]
	 *                      group 이 있으면 묶음별. 호스트별인데 file 이 비었으면 설정을 풀고 묶음을 따른다.
	 */
	public function savePlans(array $plans): array {
		$rows = [];
		$user = ['status' => 'set', 'userid' => CWebUser::$data['userid'], 'username' => CWebUser::$data['username']];

		foreach ($plans as $plan) {
			$error = $this->planProblem($plan);

			if ($error !== null) {
				return ['error' => $error];
			}

			$columns = self::planColumns($plan) + $user;

			if ($plan['group'] !== '') {
				$rows[] = ['kind' => 'group', 'hostid' => 0, 'lane' => $plan['group'], 'reason' => '묶음 설정'] + $columns;
				continue;
			}

			$hosts = $plan['hostids']
				? API::Host()->get(['output' => ['hostid', 'host', 'name'], 'hostids' => $plan['hostids'], 'editable' => true])
				: [];

			foreach ($hosts as $host) {
				$rows[] = ['kind' => 'file', 'reason' => $plan['file'] !== '' ? '이 호스트만 따로 설정' : '따로 설정한 것을 풀고 묶음 설정 사용']
					+ $host + $columns;
			}
		}

		if (!$rows || !$this->repository->insertAll($rows)) {
			return ['error' => '패치 설정을 저장하지 못했습니다.'];
		}

		foreach ($plans as $plan) {
			$this->log->write('INFO', '패치 설정 저장', [
				'대상' => $plan['group'] !== '' ? '묶음 '.$plan['group'] : '호스트 '.count($plan['hostids']).'대',
				'파일' => $plan['file'] !== '' ? $plan['file'] : '(없음)', '받을 경로' => $plan['dir'], '스크립트' => $plan['script'],
				'재기동' => $plan['restart'], '사용자' => CWebUser::$data['username']
			]);
		}

		return ['saved' => count($rows)];
	}

	// ── 패치 파일 올리기 / 지우기 ────────────────────────────────────────────

	public function uploads(): Uploads {
		return new Uploads($this->conf);
	}

	/** 화면에 줄 파일 목록. */
	public function files(): array {
		$files = [];

		foreach (Rules::listFiles($this->conf)['files'] as $name => $file) {
			$name = (string) $name;
			$files[] = ['name' => $name, 'os' => $file['os'],
				'package' => Rules::isPackage($name, $this->conf),
				'auto' => array_map(fn($os) => Rules::installScript($os, $name, $this->conf),
					['linux' => 'linux', 'aix' => 'aix', 'windows' => 'windows']
				),
				'version' => Rules::targetVersion($name, $this->conf),
				// 설정 파일에만 적힌 파일은 크기를 모르고, 여기서 지울 수도 없다.
				'size' => $file['path'] !== null ? (int) @filesize($file['path']) : null,
				'time' => $file['path'] !== null ? date('Y-m-d H:i', (int) @filemtime($file['path'])) : ''
			];
		}

		return $files;
	}

	/** 지금 쓰고 있어서 바꾸거나 지우면 안 되는 이유. */
	private function fileInUse(string $name): ?string {
		$n = $this->repository->unfinishedWith($name);

		return $n > 0 ? '이 파일로 패치 중이거나 대기 중인 서버가 '.$n.'대 있습니다. 끝난 뒤에 하세요' : null;
	}

	public function upload(string $name, string $key, int $offset, int $total, bool $overwrite, string $chunk): array {
		$error = $overwrite ? $this->fileInUse($name) : null;
		$result = $error !== null ? ['error' => $error] : $this->uploads()->receive($name, $key, $offset, $total, $overwrite, $chunk);

		if (array_key_exists('done', $result) || array_key_exists('error', $result)) {
			$this->log->write(array_key_exists('done', $result) ? 'OK' : 'FAIL', '패치 파일 올리기', ['파일' => $name, '크기' => $total,
				'덮어쓰기' => $overwrite ? '예' : '', 'sha256' => $result['sha256'] ?? '', '사유' => $result['error'] ?? '',
				'사용자' => CWebUser::$data['username']
			]);
		}

		return array_key_exists('done', $result) ? $result + ['files' => $this->files()] : $result;
	}

	public function deleteFile(string $name): ?string {
		$plans = $this->repository->plansWith($name);
		$error = $this->fileInUse($name) ?? ($plans
			? '이 파일을 쓰도록 설정된 곳이 있습니다: '.implode(', ', array_slice($plans, 0, 5)).(count($plans) > 5 ? ' 외 '.(count($plans) - 5) : '')
				.'. 먼저 다른 파일로 바꾸세요'
			: $this->uploads()->delete($name)
		);
		$this->log->write($error === null ? 'OK' : 'FAIL', '패치 파일 지우기', ['파일' => $name, '사유' => $error ?? '',
			'사용자' => CWebUser::$data['username']
		]);

		return $error;
	}

	public function checkFile(string $name): array {
		$file = Rules::listFiles($this->conf)['files'][$name] ?? null;

		return $file !== null && $file['path'] !== null ? Uploads::checkOpen($file) : ['error' => '패치 폴더에 없는 파일입니다: '.$name];
	}

	// ── 작업자 ──────────────────────────────────────────────────────────────

	/**
	 * 대기열이 빌 때까지 하나씩 처리한다. 화면을 닫아도 계속 돈다.
	 * 자리(workers)가 다 찼으면 바로 끝난다. 여러 번 불러도 된다.
	 */
	public function work(): void {
		$slot = $this->repository->takeSlot();

		if ($slot === null) {
			return;
		}

		$pauses = 0;

		try {
			while (true) {
				$job = $this->repository->claim();

				if ($job === null) {
					$progress = $this->repository->progress();

					if ($progress['queued'] + $progress['working'] + $progress['running'] === 0) {
						break;
					}

					sleep(1);
					continue;
				}

				$id = (int) $job['row']['id'];

				try {
					$this->handle($job['task'], $job['row']);
					$pauses = 0;
				}
				catch (WorkerPause $e) {
					// 하던 일을 되돌려 놓고, Zabbix 서버가 잠깐 내려간 것이면 다시 올라오길 기다린다 (최대 10분).
					$this->repository->giveBack($id, $e->getMessage());
					$this->log->write('WARN', '작업자 대기', ['호스트' => $job['row']['host'], '실행번호' => $id, '사유' => $e->getMessage()]);

					if ($e->logged_out || ++$pauses > 40) {
						break;
					}

					sleep(15);
				}
				catch (\Throwable $e) {
					$this->save($job['row'], ['status' => 'fail', 'fail_type' => Rules::FAIL_ETC,
						'reason' => '내부 오류: '.$e->getMessage().' ('.basename($e->getFile()).':'.$e->getLine().')'
					]);
				}

				// 오래 도는 요청이라 코어가 쌓는 메시지를 비운다.
				\get_and_clear_messages();
			}
		}
		finally {
			$this->repository->freeSlot($slot);
		}
	}

	private function handle(string $task, array $row): void {
		$host = $this->getHost((string) $row['hostid']);

		if ($host === null) {
			$this->save($row, ['status' => 'fail', 'fail_type' => Rules::FAIL_ETC,
				'reason' => '호스트가 없거나 사용 중지됨'
			]);

			return;
		}

		$result = match ($task) {
			'survey' => $this->survey($host, $row, true),
			'upgrade' => $this->start($host, $row),
			'judge' => $this->judge($host, $row)
		};

		// null: 시작 직전에 중지되었거나 다른 작업자가 이어받았다.
		if ($result !== null) {
			$this->save($row, $result);
		}
	}

	/** 결과를 표에 저장하고, 상태나 단계가 바뀌었으면 로그 파일에도 남긴다. 연속 실패면 그 묶음을 멈춘다. */
	private function save(array $row, array $values): void {
		$this->repository->finish((int) $row['id'], $values);

		$now = $values + $row;
		$step = (int) $now['step'];

		// 시작은 start() 가 이미 남겼다.
		if ($now['status'] === 'running' && ($step === (int) $row['step'] || (int) $row['launched'] === 0)) {
			return;
		}

		$survey = $row['kind'] === 'survey';
		$fail_type = $now['fail_type'];
		$this->log->write(
			$now['status'] === 'fail' ? 'FAIL' : ($fail_type !== '' ? 'WARN' : ($now['status'] === 'ok' ? 'OK' : 'INFO')),
			$survey ? '조사' : '패치',
			[
				'호스트' => $now['host'],
				'단계' => $survey ? '' : $step.'/6 '.(Rules::STEPS[$step] ?? ''),
				'실패 유형' => $fail_type,
				'사유' => $now['reason'],
				'조치' => $fail_type !== '' ? (Rules::HINTS[$fail_type] ?? '') : '',
				'묶음' => $row['lane'],
				'파일' => $now['file'],
				'버전' => $survey ? $now['version_now'] : $now['version_from'].' → '.$now['version_to'].' (현재 '.$now['version_now'].')',
				'스크립트' => $now['script_name'],
				'대상 서버 로그' => !$survey && $now['work_dir'] !== '' && $now['status'] === 'fail'
					? $now['work_dir'].($now['os'] === 'windows' ? '\\' : '/').'log'
					: '',
				'실행번호' => $row['id'],
				'사용자' => $row['username']
			],
			$now['status'] === 'fail' ? (string) ($values['output'] ?? '') : ''
		);

		if (!$survey && $now['status'] === 'fail') {
			$stopped = $this->repository->stopIfFailing($row);

			if ($stopped > 0) {
				$this->log->write('WARN', '자동 중지', ['묶음' => $row['lane'], '패치하지 않은 서버' => $stopped.'대',
					'사유' => '연속 '.$this->conf['stop_after_fail'].'대 실패'
				]);
			}
		}
	}

	// ── 조사 ────────────────────────────────────────────────────────────────

	/**
	 * 서버에 에이전트가 어떻게 설치되어 있고 어떤 방법으로 패치할 수 있는지. 대상 서버를 바꾸지 않는다.
	 *
	 * @param bool $check_net  패치 파일 주소에 접속되는지도 본다
	 *
	 * @return array  표에 쓸 값 + markers(표에는 안 들어감). 조사를 끝냈으면 status=ok 이고, 패치할 수 있는지는 route 에 있다.
	 */
	private function survey(array $host, array $row, bool $check_net): array {
		$info = ['os' => $row['os'], 'version' => $row['os_version']];
		$fail = static fn(string $type, string $reason, array $more = []): array => ['status' => 'fail',
			'fail_type' => $type, 'reason' => $reason, 'markers' => []
		] + $more;

		if ($info['os'] === '') {
			// 원격 명령이 꺼져 있어도 되는 기본 아이템으로 OS 를 물어본다.
			[$ok, $uname] = $this->runItem($host, 'system.uname');

			if (!$ok) {
				return $fail(Rules::failType($uname), $uname);
			}

			$info = Rules::detectOs(['system.uname' => $uname], ['os_items' => [['key' => 'system.uname', 'os' => null]]]);

			if ($info['os'] === '') {
				return $fail(Rules::FAIL_NO_OS, 'Linux, AIX, Windows 가 아님: '.$uname);
			}
		}

		$os = $info['os'];
		$base = ['os' => $os, 'os_version' => $info['version'],
			'os_group' => Rules::groupOf($os, $info['version'], $this->conf), 'step' => 1
		];
		[$ok, $version] = $this->runItem($host, 'agent.version');

		if (!$ok) {
			return $fail(Rules::failType($version), $version, $base);
		}

		$base['version_now'] = $version;
		$base['script_name'] = $os === 'windows' ? 'survey_windows.ps1' : 'survey_unix.sh';
		[$ok, $output] = $this->runItem($host, Rules::runKey(Rules::surveyCommand($os, $this->conf)));

		if (!$ok) {
			$type = Rules::failType($output);

			// 원격 명령이 꺼진 서버는 다시 물어봐도 같다. 사람이 설정을 바꿔야 한다.
			return $fail($type, $output, $base + ($type === Rules::FAIL_REMOTE_OFF ? ['route' => Rules::ROUTE_MANUAL] : []));
		}

		$markers = Rules::markers($output);

		if (($markers['END'] ?? '') !== '1') {
			return $fail(Rules::FAIL_ETC, '조사 결과를 끝까지 읽지 못함', $base + ['output' => $output]);
		}

		$net = null;
		$command = $check_net && ($markers['DL'] ?? '') !== 'none' ? Rules::checkUrlCommand($os, $this->conf) : null;

		if ($command !== null) {
			[$ok, $net_output] = $this->runItem($host, Rules::runKey($command));
			$net = $ok && (Rules::markers($net_output)['NET'] ?? '') === '1';
			$output .= "\n".$net_output;
		}

		$judged = Rules::judgeSurvey($os, $markers, $net);

		return $base + ['status' => 'ok', 'install_type' => $judged['type'], 'route' => $judged['route'],
			'fail_type' => $judged['fail_type'], 'reason' => $judged['reason'], 'output' => $output, 'markers' => $markers
		];
	}

	// ── 패치 ────────────────────────────────────────────────────────────────

	/** 다시 조사해서 문제가 없으면 패치를 시작한다. @return array|null 표에 쓸 값. 시작하면 안 되게 됐으면 null */
	private function start(array $host, array $row): ?array {
		$id = (int) $row['id'];
		$name = $row['file'];
		$this->repository->finish($id, ['step' => 1, 'reason' => '사전 확인 중']);

		// PID 처럼 바뀌는 값이 필요해서 전에 조사했어도 다시 한다.
		$found = $this->survey($host, $row, false);
		$markers = $found['markers'];
		$found['version_from'] = $found['version_now'] ?? '';
		$end = static fn(string $status, string $fail_type, string $reason): array
			=> ['status' => $status, 'fail_type' => $fail_type, 'reason' => $reason] + $found;

		if ($found['status'] === 'fail') {
			return $found;
		}

		if ($name !== '' && $found['version_now'] === $row['version_to']) {
			return ['step' => 6] + $end('ok', '', '이미 대상 버전');
		}

		// 파일
		$os = $found['os'];
		$file = Rules::listFiles($this->conf)['files'][$name] ?? null;

		if ($file === null) {
			return $end('fail', Rules::FAIL_NO_FILE,
				$name === '' ? '패치 파일을 고르지 않음' : '패치 파일 목록에 없는 파일: '.$name
			);
		}

		if ($file['os'] !== null && $file['os'] !== $os) {
			return $end('fail', Rules::FAIL_WRONG_FILE,
				Rules::OS_LABELS[$file['os']].' 파일을 '.Rules::OS_LABELS[$os].' 서버에 골랐음'
			);
		}

		if (!Rules::fitsType($name, $found['install_type'], $this->conf)) {
			return $end('fail', Rules::FAIL_WRONG_FILE, $found['install_type'] === 'package'
				? '패키지('.$markers['PKG'].')로 설치된 서버에 압축 파일을 골랐음'
				: '압축으로 설치된 서버('.$markers['BIN'].')에 패키지 파일을 골랐음'
			);
		}

		try {
			$install = Scripts::resolve($row['script_ref'], $os, $name, $this->conf);
		}
		catch (\InvalidArgumentException $e) {
			return $end('fail', Rules::FAIL_NO_INSTALL, $e->getMessage());
		}

		if ($install === null) {
			return $end('fail', Rules::FAIL_NO_INSTALL, '스크립트를 고르지 않았고, '.$os.' '.$name.' 의 기본 스크립트도 없음');
		}

		if (!Rules::validDir($row['dest_dir'], $os)) {
			return $end('fail', Rules::FAIL_ETC, '받을 경로가 이 OS 의 경로가 아님: '.$row['dest_dir']);
		}

		if (!preg_match('#^https?://#i', $file['url'])) {
			return $end('fail', Rules::FAIL_DOWNLOAD, '설정 파일에 patch_url 이 없음');
		}

		// 권한
		if (!in_array($found['route'], [Rules::ROUTE_ROOT, Rules::ROUTE_OWNER], true)) {
			return $end('fail', $found['fail_type'], $found['reason']);
		}

		// 시작. 줄 번호(id)를 대상 서버의 status 파일에 써서 이번 실행의 상태인지 구별한다.
		$file['size'] = $file['path'] !== null ? (@filesize($file['path']) ?: null) : null;
		$file['sha256'] = $file['path'] !== null ? self::sha256($file['path']) : null;
		$dir = Rules::workDir($os, $found['route'], $markers, $this->conf);

		try {
			$launch = Rules::launch($os, $file, $id, $dir, $row['version_to'], $markers, $this->conf,
				['dir' => $row['dest_dir'], 'install' => $install, 'restart' => $row['restart_by']]
			);
		}
		catch (\InvalidArgumentException $e) {
			return $end('fail', Rules::FAIL_ETC, $e->getMessage());
		}

		// 보내기 전에 남긴다. 이 뒤에 작업자가 죽어도 다시 보내지 않고 결과 확인으로 넘어간다.
		$confirmed = $this->repository->confirmLaunch($id, ['status' => 'working', 'step' => 2, 'launched' => time(),
			'work_dir' => $dir, 'script_name' => implode(' + ', $launch['names']), 'script' => $launch['script']
		] + $found);

		if (!$confirmed) {
			$this->log->write('WARN', '패치 시작 안 함', ['호스트' => $row['host'], '실행번호' => $id,
				'사유' => '시작 직전에 중지되었거나 다른 작업자가 이미 시작함'
			]);

			return null;
		}

		$this->log->write('INFO', '패치 시작', ['호스트' => $row['host'], '파일' => $name, '설치 방식' => $found['install_type'],
			'권한' => $found['reason'], '작업 폴더' => $dir, '받을 경로' => $row['dest_dir'], '재기동' => $row['restart_by'],
			'스크립트' => implode(' + ', $launch['names']), '실행번호' => $id,
			'사용자' => $row['username']
		]);
		[$ok, $output] = $this->runItem($host, Rules::runKey($launch['command']));

		if ($ok && (Rules::markers($output)['STARTED'] ?? '') !== (string) $id) {
			$no_dir = array_key_exists('NODIR', Rules::markers($output));

			if (array_key_exists('BUSY', Rules::markers($output))) {
				return ['status' => 'fail', 'fail_type' => Rules::FAIL_BUSY, 'output' => $output,
					'reason' => '이 서버에서 앞선 패치가 아직 돌고 있어 시작하지 않음: '.$dir
				];
			}

			return ['status' => 'fail', 'fail_type' => $no_dir ? Rules::FAIL_PERM : Rules::FAIL_ETC, 'output' => $output,
				'reason' => $no_dir ? '작업 폴더를 만들 수 없음: '.$dir : '패치 명령을 시작하지 못함'
			];
		}

		// 응답만 못 받았을 수 있다. 실패로 단정하지 않고 결과 확인에서 판정한다.
		if (!$ok) {
			$this->log->write('WARN', '패치 시작 응답 없음', ['호스트' => $row['host'], '사유' => $output, '실행번호' => $id]);
		}

		return ['status' => 'running', 'fail_type' => '', 'step' => 2,
			'reason' => $ok ? '대상 서버에서 진행 중' : '시작 응답을 받지 못해 결과 확인 중: '.$output
		];
	}

	/** 같은 파일을 서버 수만큼 다시 계산하지 않는다. */
	private static function sha256(string $path): ?string {
		static $cache = [];
		$key = $path.'|'.@filemtime($path).'|'.@filesize($path);

		return $cache[$key] ??= (@hash_file('sha256', $path) ?: null);
	}

	/** 패치 중인 서버의 결과. @return array 표에 쓸 값 (아직이면 status=running) */
	private function judge(array $host, array $row): array {
		$expired = time() - (int) $row['launched'] > (int) $this->conf['verify_timeout'];
		[$alive, $version] = $this->runItem($host, 'agent.version');

		if (!$alive) {
			return $expired
				? ['status' => 'fail', 'fail_type' => Rules::FAIL_NO_AGENT,
					'reason' => '패치 후 응답 없음. 에이전트가 내려갔을 수 있어 서버에서 직접 확인 필요: '.$version
				]
				: ['status' => 'running', 'reason' => '에이전트 응답 대기 중'];
		}

		[$ok, $output] = $this->runItem($host, Rules::runKey(Rules::statusCommand($row['os'], $row['work_dir'])));
		[$stage, $fail_type] = $ok ? Rules::judgeStatus($output, (int) $row['id']) : ['', null];
		$result = ['version_now' => $version]
			+ ($stage !== '' ? ['output' => $output, 'step' => Rules::stepOf($stage)] : []);

		if ($version === $row['version_to'] && $fail_type === null) {
			// 설치 스크립트가 아직 끝나지 않았으면(재기동 직전 등) 조금 더 기다린다.
			if ($ok && $stage !== 'DONE' && !$expired) {
				return $result + ['status' => 'running', 'reason' => '마무리 중'];
			}

			return ['status' => 'ok', 'fail_type' => '', 'step' => 6, 'reason' => $ok
				? ''
				: '업그레이드됨. 단 원격 명령이 되지 않음: '.$output
			] + $result;
		}

		if ($fail_type !== null) {
			return $result + ['status' => 'fail', 'fail_type' => $fail_type,
				'reason' => Rules::lastLines($output).' (현재 버전 '.$version.')'
			];
		}

		if (!$expired) {
			$stages = ['QUEUED' => '시작 대기 중', 'DOWNLOADING' => '내려받는 중', 'INSTALLING' => '설치 중',
				'RESTARTING' => '재기동 중', 'DONE' => '설치 끝, 새 버전 응답 대기 중'
			];

			return $result + ['status' => 'running', 'reason' => $stages[$stage] ?? '진행 상태 확인 중'];
		}

		if ($stage === 'DONE') {
			return $result + ['status' => 'fail', 'fail_type' => Rules::FAIL_VERSION,
				'reason' => '설치는 끝났지만 현재 '.$version.', 목표 '.$row['version_to'].'. 재기동이나 설치 경로 확인 필요'
			];
		}

		return $result + ['status' => 'fail',
			'fail_type' => $ok ? Rules::FAIL_ETC : Rules::failType($output),
			'reason' => '제한 시간 안에 끝나지 않음 (단계: '.($stage !== '' ? $stage : '시작 확인 안 됨').')'.($ok ? '' : ': '.$output)
		];
	}
}
