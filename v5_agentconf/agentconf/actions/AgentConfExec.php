<?php
/**
 * 대상 한 건에 한 단계 실행 (화면 JS 가 호스트마다 부른다). 기록을 저장하고 JSON 으로 돌려준다.
 *
 * mode
 *   patch   : 적용 → 확인(고른 경우)            ← "전체" 의 첫 단계도 이것
 *   apply   : 적용 스크립트만
 *   check   : 확인 스크립트만
 *   restart : 재기동 스크립트만 (설정 변경 O 인 호스트만. 아니면 확인부터)
 *   verify  : 재기동 후 응답 확인 한 번 (final=0 이면 실패해도 기록 안 하고 wait 로 돌려줌)
 */

namespace Modules\AgentConf\Actions;

use CController;
use CControllerResponseData;
use Modules\AgentConf\Lib\AgentConfService;
use Modules\AgentConf\Lib\Store;

require_once dirname(__DIR__).'/lib/SimpleZip.php';
require_once dirname(__DIR__).'/lib/Xlsx.php';
require_once dirname(__DIR__).'/lib/Store.php';
require_once dirname(__DIR__).'/lib/AgentConfService.php';

class AgentConfExec extends CController {

	protected function checkInput() {
		$ret = $this->validateInput([
			'runid' => 'required|string',
			'key' => 'required|string',
			'mode' => 'required|in patch,apply,check,restart,verify',
			'apply' => 'required|int32',
			'check' => 'required|int32',
			'restart' => 'required|int32',
			'ip' => 'required|string|not_empty',
			'skip_unavailable' => 'in 0,1',
			'final' => 'in 0,1'
		]);

		if (!$ret) {
			$this->setResponse(new CControllerResponseData(['json' => ['error' => '입력값 오류']]));
		}

		return $ret;
	}

	protected function checkPermissions() {
		return ($this->getUserType() == USER_TYPE_SUPER_ADMIN);
	}

	private function reply(array $json): void {
		$this->setResponse(new CControllerResponseData(['json' => $json]));
	}

	protected function doAction() {
		@set_time_limit(ZBX_SCRIPT_TIMEOUT * 3 + 30);

		$conf = AgentConfService::loadConfig();
		$store = Store::fromConfig($conf);
		$runid = $this->getInput('runid');
		$key = $this->getInput('key');
		$mode = $this->getInput('mode');
		$ip = trim($this->getInput('ip'));

		if (!$store->hasRun($runid)) {
			$this->reply(['error' => '업로드를 찾을 수 없습니다.']);

			return;
		}

		$target = null;
		foreach ($store->getTargets($runid) as $t) {
			if ($t['key'] === $key) {
				$target = $t;
				break;
			}
		}

		if ($target === null) {
			$this->reply(['error' => '대상 행을 찾을 수 없습니다.']);

			return;
		}

		$scripts = [
			'apply' => (int) $this->getInput('apply'),
			'check' => (int) $this->getInput('check'),
			'restart' => (int) $this->getInput('restart')
		];

		// 고른 스크립트가 실제로 있는지 (없는 ID 로 서버에 요청하지 않게)
		$exists = AgentConfService::getScripts();
		foreach ($scripts as $id) {
			if ($id && !isset($exists[$id])) {
				$this->reply(['error' => '스크립트 '.$id.' 없음']);

				return;
			}
		}

		$need = ['patch' => 'apply', 'apply' => 'apply', 'check' => 'check', 'restart' => 'restart'];
		if (isset($need[$mode]) && !$scripts[$need[$mode]]) {
			$label = ['apply' => '적용', 'check' => '확인', 'restart' => '재기동'][$need[$mode]];
			$this->reply(['error' => $label.' 스크립트를 고르지 않았습니다.']);

			return;
		}

		$state = $store->getStates($runid)[$key] ?? AgentConfService::emptyState();
		$recs = [];
		$wait = '';

		if ($mode === 'verify') {
			[$rec, $wait] = AgentConfService::stepVerify($target, $scripts, $state, $ip, $mode, $conf,
				(bool) $this->getInput('final', 1)
			);
			if ($rec !== null) {
				$recs[] = $rec;
			}
		}
		else {
			$block = AgentConfService::precheck($target, (bool) $this->getInput('skip_unavailable', 1));

			if ($block !== null) {
				$step = ($mode === 'patch') ? 'apply' : $mode;
				$rec = AgentConfService::makeRec($target, $step, $mode, $scripts[$step], $ip);
				$rec['reason'] = $block;
				if ($step === 'restart') {
					$rec['rst'] = 'X';
				}
				else {
					$rec['cfg'] = 'X';
				}
				$recs[] = $rec;
			}
			elseif ($mode === 'patch' || $mode === 'apply') {
				$rec = AgentConfService::stepApply($target, $scripts['apply'], $ip, $mode);
				$recs[] = $rec;
				// 적용 스크립트가 돌았으면 확인 스크립트로 한 번 더 본다 (확인 결과가 최종).
				$applied = (strpos($rec['reason'], '적용 실패') !== 0);
				if ($mode === 'patch' && $scripts['check'] && $applied) {
					$recs[] = AgentConfService::stepCheck($target, $scripts['check'], $ip, $mode);
				}
			}
			elseif ($mode === 'check') {
				$recs[] = AgentConfService::stepCheck($target, $scripts['check'], $ip, $mode);
			}
			elseif ($mode === 'restart') {
				$recs = AgentConfService::stepRestart($target, $scripts, $state, $ip, $mode, $conf);
			}
		}

		foreach ($recs as $rec) {
			$store->appendResult($runid, $rec);
			$state = AgentConfService::foldState($state, $rec);
		}

		$this->reply([
			'key' => $key,
			'mode' => $mode,
			'wait' => $wait,
			'records' => array_map(function ($r) {
				return [
					'step' => $r['step'],
					'ok' => $r['ok'],
					'reason' => $r['reason'],
					'out' => mb_substr($r['out'], 0, 2000)
				];
			}, $recs),
			'cfg' => $state['cfg'],
			'rst' => $state['rst'],
			'rst_clock' => $state['rst_clock'],
			'rst_req' => !empty($state['rst_req']),
			'overall' => AgentConfService::overall($state),
			'cell' => AgentConfService::cellText($state),
			'detail' => AgentConfService::detailText($state),
			'clock' => $state['clock'] ? date('m-d H:i:s', $state['clock']) : ''
		]);
	}
}
