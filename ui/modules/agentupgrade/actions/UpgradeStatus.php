<?php declare(strict_types = 0);
/*
 * 진행 상황: since 이후에 바뀐 호스트와 남은 일의 수.
 */

namespace Modules\AgentUpgrade\Actions;

use Modules\AgentUpgrade\Includes\UpgradeService;

class UpgradeStatus extends BaseJson {

	protected const FIELDS = ['since' => 'required|int32'];

	protected function doAction(): void {
		$service = new UpgradeService();

		// 같은 초에 바뀐 것을 놓치지 않도록 조금 겹쳐서 준다. 화면은 같은 값을 다시 받아도 된다.
		$this->respond(['now' => time() - 2, 'progress' => $service->repository()->progress(),
			'changes' => $service->changes((int) $this->getInput('since'))
		]);
	}
}
