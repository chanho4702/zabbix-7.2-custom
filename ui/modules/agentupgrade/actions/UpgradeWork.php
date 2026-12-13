<?php declare(strict_types = 0);
/*
 * 작업자. 응답을 먼저 보내고 연결을 끊은 뒤, 대기열이 빌 때까지 웹 서버에서 계속 일한다.
 * 화면은 할 일이 있는 동안 주기적으로 부르고, 자리(workers)가 차 있으면 바로 끝난다.
 */

namespace Modules\AgentUpgrade\Actions;

use Modules\AgentUpgrade\Includes\UpgradeService;

class UpgradeWork extends BaseJson {

	protected const FIELDS = [];

	protected function doAction(): void {
		ignore_user_abort(true);
		set_time_limit(0);

		while (ob_get_level() > 0) {
			ob_end_clean();
		}

		header('Content-Type: application/json');
		header('Content-Length: 2');
		header('Connection: close');
		echo '{}';

		if (function_exists('fastcgi_finish_request')) {
			fastcgi_finish_request();
		}
		else {
			flush();
		}

		(new UpgradeService())->work();

		exit;
	}
}
