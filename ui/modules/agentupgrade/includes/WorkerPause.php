<?php declare(strict_types = 0);
/*
 * 호스트의 실패가 아니라 작업자가 멈춰야 하는 상황: 로그인이 끝났거나 Zabbix 서버에 접속할 수 없다.
 */

namespace Modules\AgentUpgrade\Includes;

class WorkerPause extends \RuntimeException {

	public function __construct(string $message, public bool $logged_out = false) {
		parent::__construct($message);
	}
}
