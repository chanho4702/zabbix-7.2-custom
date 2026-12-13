<?php declare(strict_types = 0);
/*
 * 호스트 한 대의 실행 기록 (최근 20건, 출력과 사용한 스크립트 포함).
 */

namespace Modules\AgentUpgrade\Actions;

use Modules\AgentUpgrade\Includes\UpgradeService;

class UpgradeHistory extends BaseJson {

	protected function doAction(): void {
		$rows = (new UpgradeService())->repository()->history([$this->getInput('hostid')], 20);

		$this->respond(['history' => array_map([UpgradeService::class, 'rowToBrowser'], $rows)]);
	}
}
