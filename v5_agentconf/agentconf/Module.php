<?php
/**
 * 에이전트 설정 일괄 변경 모듈 (Zabbix 5.0).
 * 관리 메뉴의 "스크립트" 아래에 메뉴를 하나 넣는다 (Super admin 만).
 */

namespace Modules\AgentConf;

use APP;
use CMenuItem;
use CWebUser;
use Core\CModule;

class Module extends CModule {

	public function init(): void {
		if (CWebUser::getType() != USER_TYPE_SUPER_ADMIN) {
			return;
		}

		$admin = APP::Component()->get('menu.main')->find(_('Administration'));
		if ($admin === null) {
			return;
		}

		$item = (new CMenuItem('에이전트 설정 일괄 변경'))
			->setAction('agentconf.view');

		if ($admin->getSubMenu()->find(_('Scripts')) !== null) {
			$admin->getSubMenu()->insertAfter(_('Scripts'), $item);
		}
		else {
			$admin->getSubMenu()->add($item);
		}
	}
}
