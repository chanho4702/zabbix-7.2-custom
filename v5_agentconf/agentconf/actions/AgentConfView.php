<?php
/**
 * 에이전트 설정 일괄 변경 화면.
 *   상단: 엑셀 업로드 → 대상 확인 → OS 별 스크립트 선택 → 실행 → 결과 엑셀 다운로드
 *   하단: 실행 결과 조회 (변경 여부, 변경된 값, 실패 사유)
 */

namespace Modules\AgentConf\Actions;

use CController;
use CControllerResponseData;
use CControllerResponseFatal;
use CPagerHelper;
use CUrl;
use Modules\AgentConf\Lib\AgentConfService;
use Modules\AgentConf\Lib\Store;

require_once dirname(__DIR__).'/lib/SimpleZip.php';
require_once dirname(__DIR__).'/lib/Xlsx.php';
require_once dirname(__DIR__).'/lib/Store.php';
require_once dirname(__DIR__).'/lib/AgentConfService.php';

class AgentConfView extends CController {

	protected function init() {
		$this->disableSIDValidation();
	}

	protected function checkInput() {
		$ret = $this->validateInput([
			'runid' => 'string',
			'filter_runid' => 'string',
			'filter_name' => 'string',
			'filter_os' => 'string',
			'filter_cfg' => 'string',
			'filter_restart' => 'string',
			'filter_from' => 'string',
			'filter_to' => 'string',
			'filter_latest' => 'in 0,1',
			'filter_set' => 'in 1',
			'filter_rst' => 'in 1',
			'page' => 'ge 1'
		]);

		if (!$ret) {
			$this->setResponse(new CControllerResponseFatal());
		}

		return $ret;
	}

	protected function checkPermissions() {
		return ($this->getUserType() == USER_TYPE_SUPER_ADMIN);
	}

	/**
	 * 하단 조회 조건 (화면과 CSV 다운로드가 같이 쓴다).
	 */
	public static function readFilter(CController $c): array {
		$day = function ($s, $end) {
			$s = trim((string) $s);
			if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) {
				return 0;
			}
			$ts = strtotime($s.($end ? ' 23:59:59' : ' 00:00:00'));

			return $ts === false ? 0 : $ts;
		};

		return [
			'runid' => (string) $c->getInput('filter_runid', ''),
			'name' => trim((string) $c->getInput('filter_name', '')),
			'os' => in_array($c->getInput('filter_os', ''), ['linux', 'aix', 'windows'], true)
				? $c->getInput('filter_os') : '',
			'cfg' => in_array($c->getInput('filter_cfg', ''), ['O', 'X', 'none'], true) ? $c->getInput('filter_cfg') : '',
			'rst' => in_array($c->getInput('filter_restart', ''), ['O', 'X', 'pending', 'none'], true)
				? $c->getInput('filter_restart') : '',
			'from_str' => (string) $c->getInput('filter_from', ''),
			'to_str' => (string) $c->getInput('filter_to', ''),
			'from' => $day($c->getInput('filter_from', ''), false),
			'to' => $day($c->getInput('filter_to', ''), true),
			'latest' => (bool) $c->getInput('filter_latest', 1)
		];
	}

	protected function doAction() {
		$conf = AgentConfService::loadConfig();
		$store = Store::fromConfig($conf);
		$store_error = $store->checkWritable();

		$runs = $store_error === null ? $store->listRuns() : [];
		$runid = $this->getInput('runid', '');
		if ($runid !== '' && !isset($runs[$runid]) && !$store->hasRun($runid)) {
			$runid = '';
		}

		$targets = [];
		$meta = [];
		if ($runid !== '') {
			$meta = $store->getMeta($runid);
			$states = $store->getStates($runid);
			foreach ($store->getTargets($runid) as $t) {
				$st = $states[$t['key']] ?? AgentConfService::emptyState();
				$t['state'] = $st;
				$t['overall'] = AgentConfService::overall($st);
				$t['detail'] = AgentConfService::detailText($st);
				$targets[] = $t;
			}
		}

		$scripts = [];
		foreach (AgentConfService::getScripts() as $s) {
			$scripts[$s['scriptid']] = $s;
		}

		// 하단 조회
		if ($this->hasInput('filter_rst')) {
			$filter = ['runid' => '', 'name' => '', 'os' => '', 'cfg' => '', 'rst' => '', 'from_str' => '', 'to_str' => '',
				'from' => 0, 'to' => 0, 'latest' => true
			];
		}
		else {
			$filter = self::readFilter($this);
		}

		$rows = $store_error === null ? $store->search($filter, $conf['search_limit']) : [];
		$counts = ['O' => 0, 'X' => 0];
		foreach ($rows as $r) {
			if ($r['overall'] !== '') {
				$counts[$r['overall']]++;
			}
		}

		$url = (new CUrl('zabbix.php'))->setArgument('action', 'agentconf.view');
		foreach (['runid' => $runid, 'filter_runid' => $filter['runid'], 'filter_name' => $filter['name'],
				'filter_os' => $filter['os'], 'filter_cfg' => $filter['cfg'], 'filter_restart' => $filter['rst'], 'filter_from' => $filter['from_str'],
				'filter_to' => $filter['to_str'], 'filter_latest' => (int) $filter['latest']] as $k => $v) {
			if ($v !== '') {
				$url->setArgument($k, $v);
			}
		}

		$page = (int) $this->getInput('page', 1);
		$paging = CPagerHelper::paginate($page, $rows, ZBX_SORT_DOWN, $url);

		$response = new CControllerResponseData([
			'conf' => $conf,
			'store_dir' => $store->getDir(),
			'store_error' => $store_error,
			'runs' => $runs,
			'runid' => $runid,
			'meta' => $meta,
			'targets' => $targets,
			'scripts' => $scripts,
			'os_list' => AgentConfService::OS_LIST,
			'filter' => $filter,
			'rows' => $rows,
			'counts' => $counts,
			'paging' => $paging
		]);
		$response->setTitle('에이전트 설정 일괄 변경');
		$this->setResponse($response);
	}
}
