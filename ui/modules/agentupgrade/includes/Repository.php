<?php declare(strict_types = 0);
/*
 * 전용 표 agent_upgrade 읽기/쓰기. 이 모듈이 DB 에 쓰는 곳은 이 파일뿐이고, 이 표에만 쓴다.
 *
 * 한 줄 = 호스트 한 대에 대한 조사(kind=survey) 또는 패치(kind=upgrade) 한 번. 다시 실행하면 새 줄을 넣는다.
 * kind=file 은 호스트별, kind=group 은 묶음별(hostid=0, lane=묶음) 패치 설정이다: 파일, 받을 경로, 스크립트, 재기동 방법.
 * 둘 다 status=set 이고, 호스트별 설정에서 file 이 비었으면 설정을 푼 것이다.
 * 호스트의 현재 상태는 kind 마다 가장 큰 id 의 줄이다. 대기열도 이 표다.
 *
 * status  queued 대기 → working 작업자가 처리 중 → running 대상 서버에서 패치 중 → ok / fail
 *         stopped 는 대기 중에 중지되어 실행하지 않은 것.
 * launched 패치 명령을 보낸 시각. 0 이면 대상 서버에 아직 아무것도 하지 않았다.
 */

namespace Modules\AgentUpgrade\Includes;

class Repository {

	private const LIMITS = ['kind' => 16, 'lane' => 255, 'host' => 128, 'name' => 128, 'os' => 16, 'os_version' => 255,
		'os_group' => 64, 'install_type' => 16, 'route' => 16, 'work_dir' => 255, 'file' => 255, 'dest_dir' => 255, 'script_ref' => 64, 'restart_by' => 16, 'version_from' => 32,
		'version_to' => 32, 'version_now' => 32, 'status' => 16, 'fail_type' => 64, 'reason' => 2048, 'output' => 20000,
		'script_name' => 255, 'script' => 60000, 'username' => 255
	];
	private const NUMBERS = ['hostid', 'userid', 'batch', 'step', 'launched', 'clock', 'updated'];

	/** 목록에 쓰는 열. output 과 script 는 커서 실행 기록을 펼칠 때만 읽는다. */
	private const LIGHT = 'u.id,u.kind,u.batch,u.lane,u.hostid,u.host,u.os,u.os_version,u.os_group,u.install_type,u.route,u.work_dir,u.file,u.dest_dir,u.script_ref,u.restart_by,'
		.'u.version_from,u.version_to,u.version_now,u.status,u.step,u.launched,u.fail_type,u.reason,u.script_name,u.username,u.clock,u.updated';

	private const UNFINISHED = "('queued','working','running')";

	/** 작업자가 이 시간(초) 동안 소식이 없으면 죽은 것으로 보고 그 줄을 되돌린다. 명령 몇 개의 제한 시간보다 길어야 한다. */
	private const STALE = 300;

	private array $conf;
	private string $table;

	public function __construct(array $conf) {
		$this->conf = $conf;
		$this->table = (string) $conf['table'];

		if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $this->table)) {
			throw new \InvalidArgumentException('설정 파일의 table 이름이 올바르지 않습니다.');
		}
	}

	// ── 표 ──────────────────────────────────────────────────────────────────

	/** 표가 있는지 보고, 없으면 만든다. */
	public function ensureTable(): bool {
		return $this->exists() || ($this->create() && $this->exists());
	}

	private static function isPostgres(): bool {
		global $DB;

		return $DB['TYPE'] === ZBX_DB_POSTGRESQL;
	}

	private function exists(): bool {
		return (bool) \DBfetch(\DBselect('SELECT 1 AS found FROM information_schema.columns WHERE table_schema='
			.(self::isPostgres() ? 'current_schema()' : 'DATABASE()').' AND table_name='.\zbx_dbstr($this->table)
			." AND column_name='restart_by'"
		));
	}

	private function create(): bool {
		$file = dirname(__DIR__).'/sql/agent_upgrade_'.(self::isPostgres() ? 'postgresql' : 'mysql').'.sql';
		$sql = preg_replace('/^--.*$/m', '', (string) file_get_contents($file));
		$sql = preg_replace('/\bagent_upgrade(_\d)?\b/', $this->table.'$1', $sql);

		foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
			if (!\DBexecute($statement)) {
				return false;
			}
		}

		return true;
	}

	// ── 줄 ──────────────────────────────────────────────────────────────────

	private static function toSql(array $row): array {
		$values = [];

		foreach ($row as $column => $value) {
			if (in_array($column, self::NUMBERS, true)) {
				// bigint 는 글자로 다룬다. 숫자만 남긴다.
				$values[$column] = ctype_digit((string) $value) ? (string) $value : '0';
			}
			elseif (array_key_exists($column, self::LIMITS)) {
				// PostgreSQL 은 NUL 과 잘못된 UTF-8 을 받지 않는다.
				$text = str_replace("\0", '', mb_scrub((string) $value, 'UTF-8'));
				$values[$column] = \zbx_dbstr(mb_substr($text, 0, self::LIMITS[$column]));
			}
		}

		return $values;
	}

	public function insert(array $row): bool {
		$values = self::toSql($row + ['output' => '', 'script' => '', 'clock' => time(), 'updated' => time()]);

		return (bool) \DBexecute('INSERT INTO '.$this->table.' ('.implode(',', array_keys($values)).') VALUES ('
			.implode(',', $values).')'
		);
	}

	/** @param string $where  더 붙일 조건 */
	public function update(int $id, array $row, string $where = ''): bool {
		$sets = [];

		foreach (self::toSql($row + ['updated' => time()]) as $column => $value) {
			$sets[] = $column.'='.$value;
		}

		return (bool) \DBexecute('UPDATE '.$this->table.' SET '.implode(',', $sets).' WHERE id='.$id.$where);
	}

	/**
	 * 작업자가 처리 중인 줄에 결과를 쓴다. 그 사이 중지되었거나, 오래 멈춰 있어 다른 작업자가 이어받아 넘어갔으면 쓰지 않는다.
	 */
	public function finish(int $id, array $row): void {
		$this->update($id, $row, " AND status='working'");
	}

	/**
	 * 패치 명령을 보내기 직전에 부른다. 이 줄의 명령을 보낼 권리는 한 번만 준다.
	 *
	 * @return bool  false 면 중지되었거나 다른 작업자가 이미 보냈으므로 보내면 안 된다.
	 */
	public function confirmLaunch(int $id, array $row): bool {
		\DBstart();
		$ok = $this->lock('claim', true);
		$mine = $ok && $this->value('SELECT COUNT(*) AS n FROM '.$this->table.' WHERE id='.$id
			." AND status='working' AND launched=0"
		) === 1;
		$ok = \DBend($ok && (!$mine || $this->update($id, $row)));
		$this->unlock('claim', true);

		return $ok && $mine;
	}

	private function rows(string $where, ?int $limit = null, string $columns = self::LIGHT): array {
		return \DBfetchArray(\DBselect('SELECT '.$columns.' FROM '.$this->table.' u WHERE '.$where, $limit));
	}

	private function value(string $sql): int {
		$row = \DBfetch(\DBselect($sql));

		return $row ? (int) $row['n'] : 0;
	}

	/** 호스트마다 kind 별 최근 줄. @return array [hostid => ['survey' => 줄, 'upgrade' => 줄, 'file' => 줄]] */
	public function latest(array $hostids): array {
		$result = [];

		if ($hostids) {
			$rows = $this->rows('u.id IN (SELECT MAX(id) FROM '.$this->table.' WHERE '.\dbConditionId('hostid', $hostids)
				.' GROUP BY hostid,kind)'
			);

			foreach ($rows as $row) {
				$result[$row['hostid']][$row['kind']] = $row;
			}
		}

		return $result;
	}

	/** 묶음별 패치 설정. @return array [묶음 => 줄] */
	public function groupPlans(): array {
		return array_column($this->rows("u.id IN (SELECT MAX(id) FROM ".$this->table." WHERE kind='group' GROUP BY lane)"),
			null, 'lane'
		);
	}

	/** 이 파일로 아직 끝나지 않은 패치의 수. */
	public function unfinishedWith(string $file): int {
		return $this->value("SELECT COUNT(*) AS n FROM ".$this->table." WHERE kind='upgrade' AND status IN ".self::UNFINISHED
			.' AND file='.\zbx_dbstr($file)
		);
	}

	/** 이 파일을 쓰도록 저장된 설정. @return array  ['묶음 RHEL 7', '호스트 web01', ...] */
	public function plansWith(string $file): array {
		$rows = $this->rows("u.id IN (SELECT MAX(id) FROM ".$this->table." WHERE kind IN ('file','group') GROUP BY kind,hostid,lane)"
			.' AND u.file='.\zbx_dbstr($file).' ORDER BY u.lane,u.host'
		);

		return array_map(static fn($row) => $row['kind'] === 'group' ? '묶음 '.$row['lane'] : '호스트 '.$row['host'], $rows);
	}

	/** 실행 기록(출력과 스크립트 포함), 최근 것부터. */
	public function history(array $hostids, int $limit, bool $with_script = true): array {
		return $hostids
			? $this->rows(\dbConditionId('u.hostid', $hostids).' ORDER BY u.id DESC', $limit,
				self::LIGHT.',u.output'.($with_script ? ',u.script' : '')
			)
			: [];
	}

	/** $since 이후에 바뀐 줄의 호스트. */
	public function changedHosts(int $since): array {
		return array_column(\DBfetchArray(\DBselect('SELECT DISTINCT hostid FROM '.$this->table.' WHERE hostid>0 AND updated>='.$since)),
			'hostid'
		);
	}

	/** 아직 끝나지 않은 줄의 수와 마지막 움직임. */
	public function progress(): array {
		$counts = ['queued' => 0, 'working' => 0, 'running' => 0];

		foreach (\DBfetchArray(\DBselect('SELECT status,COUNT(*) AS n FROM '.$this->table.' WHERE status IN '.self::UNFINISHED
				.' GROUP BY status')) as $row) {
			$counts[$row['status']] = (int) $row['n'];
		}

		$last = array_sum($counts) ? $this->value('SELECT MAX(updated) AS n FROM '.$this->table) : time();

		return $counts + ['idle' => max(0, time() - $last)];
	}

	/** 여러 줄을 한꺼번에 넣는다. 하나라도 안 되면 모두 취소한다. */
	public function insertAll(array $rows): bool {
		\DBstart();
		$ok = true;

		foreach ($rows as $row) {
			$ok = $ok && $this->insert($row);
		}

		return \DBend($ok);
	}

	// ── 대기열 ──────────────────────────────────────────────────────────────

	/** 실행 중이 아닌 호스트만 대기열에 넣는다. @return int|null 넣은 수, 실패하면 null */
	public function enqueue(array $rows): ?int {
		$n = 0;
		\DBstart();
		$ok = $this->lock('claim', true);
		$busy = array_flip(array_column(\DBfetchArray(\DBselect(
			'SELECT DISTINCT hostid FROM '.$this->table.' WHERE status IN '.self::UNFINISHED
		)), 'hostid'));

		foreach ($rows as $row) {
			if ($ok && !array_key_exists($row['hostid'], $busy)) {
				$ok = $this->insert($row + ['status' => 'queued']);
				$n++;
			}
		}

		$ok = \DBend($ok);
		$this->unlock('claim', true);

		return $ok ? $n : null;
	}

	/**
	 * 대기 중인 것과, 작업자가 집었지만 아직 패치 명령을 보내지 않은 것을 중지한다.
	 *
	 * @return int 중지한 수
	 */
	public function stopQueued(string $reason, string $where = '1=1'): int {
		$where = "(status='queued' OR (status='working' AND launched=0)) AND ".$where;
		\DBstart();
		$ok = $this->lock('claim', true);
		$n = $ok ? $this->value('SELECT COUNT(*) AS n FROM '.$this->table.' WHERE '.$where) : 0;
		$ok = $ok && \DBexecute('UPDATE '.$this->table." SET status='stopped',updated=".time().',reason='.\zbx_dbstr($reason)
			.' WHERE '.$where
		);
		$ok = \DBend($ok);
		$this->unlock('claim', true);

		return $ok ? $n : 0;
	}

	/**
	 * 작업자가 다음에 할 일 하나를 집는다 (status 를 working 으로 바꾼다).
	 *
	 * @return array|null  ['task' => 'judge'|'upgrade'|'survey', 'row' => 줄]. 지금 할 일이 없으면 null
	 */
	public function claim(): ?array {
		\DBstart();
		$ok = $this->lock('claim', true);
		$job = $ok ? $this->pick() : null;

		if ($job !== null) {
			$ok = $this->update((int) $job['row']['id'], ['status' => 'working']);
		}

		$ok = \DBend($ok);
		$this->unlock('claim', true);

		return $ok ? $job : null;
	}

	/** 집었던 일을 되돌린다. 패치 명령을 보낸 뒤면 결과 확인으로, 아니면 대기로. */
	public function giveBack(int $id, string $reason): void {
		\DBexecute('UPDATE '.$this->table." SET status=CASE WHEN launched>0 THEN 'running' ELSE 'queued' END,reason="
			.\zbx_dbstr($reason).',updated='.time().' WHERE id='.$id." AND status='working'"
		);
	}

	private function pick(): ?array {
		$now = time();

		// 작업자가 죽어서 남은 줄: 패치 명령을 보낸 적이 있으면 결과 확인으로, 아니면 대기로 되돌린다.
		\DBexecute('UPDATE '.$this->table." SET status=CASE WHEN launched>0 THEN 'running' ELSE 'queued' END"
			." WHERE status='working' AND updated<".($now - self::STALE)
		);

		// 1) 패치 중인 서버의 결과 확인
		$row = $this->rows("u.status='running' AND u.updated<=".($now - (int) $this->conf['poll_interval'])
			.' ORDER BY u.updated,u.id', 1
		);

		if ($row) {
			return ['task' => 'judge', 'row' => $row[0]];
		}

		// 2) 새 패치. 묶음마다 성공한 수에 따라 동시에 할 수 있는 수가 늘어난다.
		$active = $this->value('SELECT COUNT(*) AS n FROM '.$this->table
			." WHERE kind='upgrade' AND status IN ('working','running')"
		);

		if ($active < (int) $this->conf['max_pending']) {
			$lanes = \DBfetchArray(\DBselect('SELECT batch,lane,MIN(id) AS id FROM '.$this->table
				." WHERE kind='upgrade' AND status='queued' GROUP BY batch,lane ORDER BY MIN(id)"
			));

			foreach ($lanes as $lane) {
				$where = 'batch='.(int) $lane['batch'].' AND lane='.\zbx_dbstr($lane['lane']);
				$count = \DBfetch(\DBselect("SELECT SUM(CASE WHEN status IN ('working','running') THEN 1 ELSE 0 END) AS active,"
					."SUM(CASE WHEN status='ok' AND launched>0 THEN 1 ELSE 0 END) AS ok FROM ".$this->table.' WHERE '.$where
				));

				if ((int) $count['active'] < Rules::rampLimit((int) $count['ok'], $this->conf)) {
					return ['task' => 'upgrade', 'row' => $this->rows('u.id='.(int) $lane['id'])[0]];
				}
			}
		}

		// 3) 조사
		$row = $this->rows("u.kind='survey' AND u.status='queued' ORDER BY u.id", 1);

		return $row ? ['task' => 'survey', 'row' => $row[0]] : null;
	}

	/** 묶음에서 패치한 서버가 연속으로 실패하면 그 묶음의 남은 서버를 멈춘다. @return int 멈춘 수 */
	public function stopIfFailing(array $row): int {
		$limit = (int) $this->conf['stop_after_fail'];
		$where = 'batch='.(int) $row['batch'].' AND lane='.\zbx_dbstr($row['lane']);
		$last = \DBfetchArray(\DBselect('SELECT status FROM '.$this->table.' WHERE '.$where
			." AND kind='upgrade' AND launched>0 AND status IN ('ok','fail') ORDER BY updated DESC,id DESC", $limit
		));

		if ($limit > 0 && count($last) == $limit && !in_array('ok', array_column($last, 'status'), true)) {
			return $this->stopQueued('묶음 '.$row['lane'].' 에서 연속 '.$limit.'대 실패해 자동 중지. 이 서버는 패치하지 않았음',
				"kind='upgrade' AND ".$where
			);
		}

		return 0;
	}

	// ── 잠금 (DB 의 이름 잠금. 표를 쓰지 않는다) ─────────────────────────────

	/** 작업자 자리. 빈 자리가 없으면 null. DB 연결이 끊기면 저절로 풀린다. */
	public function takeSlot(): ?string {
		for ($i = 1; $i <= (int) $this->conf['workers']; $i++) {
			if ($this->lock('worker'.$i, false)) {
				return 'worker'.$i;
			}
		}

		return null;
	}

	public function freeSlot(string $slot): void {
		$this->unlock($slot, false);
	}

	/** @param bool $in_transaction  true 면 얻을 때까지 기다리고 트랜잭션이 끝날 때 풀린다 (MySQL 은 unlock 에서). */
	private function lock(string $name, bool $in_transaction): bool {
		if (self::isPostgres()) {
			$key = $this->lockKey($name);

			return $in_transaction
				? (bool) \DBfetch(\DBselect('SELECT pg_advisory_xact_lock('.$key.')'))
				: $this->value('SELECT CASE WHEN pg_try_advisory_lock('.$key.') THEN 1 ELSE 0 END AS n') === 1;
		}

		return $this->value('SELECT GET_LOCK('.\zbx_dbstr($this->lockName($name)).','.($in_transaction ? 30 : 0).') AS n') === 1;
	}

	private function unlock(string $name, bool $in_transaction): void {
		if (!self::isPostgres()) {
			\DBfetch(\DBselect('SELECT RELEASE_LOCK('.\zbx_dbstr($this->lockName($name)).') AS n'));
		}
		elseif (!$in_transaction) {
			\DBfetch(\DBselect('SELECT pg_advisory_unlock('.$this->lockKey($name).')'));
		}
	}

	/** PostgreSQL 잠금 번호 두 개 (부호 있는 32비트). */
	private function lockKey(string $name): string {
		return implode(',', array_map(static fn($n) => $n > 0x7fffffff ? $n - 0x100000000 : $n,
			[crc32($this->table), crc32($name)]
		));
	}

	private function lockName(string $name): string {
		global $DB;

		return substr(md5($DB['DATABASE'].'.'.$this->table), 0, 16).'.'.$name;
	}
}
