<?php declare(strict_types = 0);
/*
 * 고른 호스트를 조사(survey) 또는 패치(upgrade) 대기열에 넣는다. 실행은 작업자(UpgradeWork)가 한다.
 */

namespace Modules\AgentUpgrade\Actions;

use Modules\AgentUpgrade\Includes\UpgradeService;

class UpgradeEnqueue extends BaseJson {

	protected const FIELDS = [
		'kind' => 'required|in survey,upgrade',
		'runs' => 'required|string'
	];

	protected function doAction(): void {
		$runs = $this->plans('runs');

		$this->respond($runs === null
			? ['error' => '대상 호스트가 없거나 입력값이 올바르지 않습니다.']
			: (new UpgradeService())->enqueue($this->getInput('kind'), $runs)
		);
	}
}
