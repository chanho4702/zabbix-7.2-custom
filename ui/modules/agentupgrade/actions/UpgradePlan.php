<?php declare(strict_types = 0);
/*
 * 묶음별, 호스트별 패치 설정(파일, 받을 경로, 스크립트, 재기동) 저장.
 */

namespace Modules\AgentUpgrade\Actions;

use Modules\AgentUpgrade\Includes\UpgradeService;

class UpgradePlan extends BaseJson {

	protected const FIELDS = ['plans' => 'required|string'];

	protected function doAction(): void {
		$plans = $this->plans('plans');

		$this->respond($plans === null
			? ['error' => '입력값이 올바르지 않습니다.']
			: (new UpgradeService())->savePlans($plans)
		);
	}
}
