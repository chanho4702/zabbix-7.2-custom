<?php declare(strict_types = 0);
/*
 * 대기 중인 것을 모두 중지한다. 이미 시작한 패치는 대상 서버에서 끝까지 가고 결과도 확인한다.
 */

namespace Modules\AgentUpgrade\Actions;

use CWebUser;
use Modules\AgentUpgrade\Includes\UpgradeService;

class UpgradeStop extends BaseJson {

	protected const FIELDS = [];

	protected function doAction(): void {
		$service = new UpgradeService();
		$n = $service->repository()->stopQueued('사용자가 중지함 ('.CWebUser::$data['username'].')');
		$service->log()->write('WARN', '사용자가 중지함', ['대기 중이던 서버' => $n.'대', '사용자' => CWebUser::$data['username']]);

		$this->respond(['ok' => true]);
	}
}
