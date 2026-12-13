<?php declare(strict_types = 0);
/*
 * 모듈의 기본 설치 스크립트를 Zabbix 스크립트(경고 → 스크립트)로 등록하고 새 목록을 돌려준다.
 */

namespace Modules\AgentUpgrade\Actions;

use Modules\AgentUpgrade\Includes\Scripts;

class UpgradeRegister extends BaseJson {

	protected const FIELDS = [];

	protected function doAction(): void {
		$this->respond(Scripts::register() + ['installers' => Scripts::all()]);
	}
}
