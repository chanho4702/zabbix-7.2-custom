<?php
/**
 * 대상 한 건 실행 (화면 JS 가 호스트마다 부른다). 결과를 저장하고 JSON 으로 돌려준다.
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
			'apply' => 'required|int32',
			'check' => 'required|int32',
			'restart' => 'required|int32',
			'ip' => 'required|string|not_empty',
			'skip_unavailable' => 'in 0,1'
		]);

		if (!$ret) {
			$this->setResponse(new CControllerResponseData(['json' => ['error' => '입력값 오류']]));
		}

		return $ret;
	}

	protected function checkPermissions() {
		return ($this->getUserType() == USER_TYPE_SUPER_ADMIN);
	}

	protected function doAction() {
		@set_time_limit(ZBX_SCRIPT_TIMEOUT * 3 + 30);

		$store = Store::fromConfig(AgentConfService::loadConfig());
		$runid = $this->getInput('runid');

		if (!$store->hasRun($runid)) {
			$this->setResponse(new CControllerResponseData(['json' => ['error' => '업로드를 찾을 수 없습니다.']]));

			return;
		}

		$target = null;
		foreach ($store->getTargets($runid) as $t) {
			if ($t['key'] === $this->getInput('key')) {
				$target = $t;
				break;
			}
		}

		if ($target === null) {
			$this->setResponse(new CControllerResponseData(['json' => ['error' => '대상 행을 찾을 수 없습니다.']]));

			return;
		}

		$scripts = [
			'apply' => (int) $this->getInput('apply'),
			'check' => (int) $this->getInput('check'),
			'restart' => (int) $this->getInput('restart')
		];

		// 고른 스크립트가 실제로 있는지 (없는 ID 로 서버에 요청하지 않게)
		$exists = AgentConfService::getScripts();
		foreach ($scripts as $k => $id) {
			if ($id && !isset($exists[$id])) {
				$this->setResponse(new CControllerResponseData(['json' => ['error' => '스크립트 '.$id.' 없음']]));

				return;
			}
		}

		$res = AgentConfService::runOne($target, $scripts, trim($this->getInput('ip')),
			(bool) $this->getInput('skip_unavailable', 1)
		);
		$store->appendResult($runid, $res);
		$res['cell'] = AgentConfService::cellText($res);

		$this->setResponse(new CControllerResponseData(['json' => $res]));
	}
}
