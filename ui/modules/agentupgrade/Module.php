<?php declare(strict_types = 0);
/*
 * 에이전트 업그레이드 모듈 (Zabbix 7.0). 관리(Administration) 메뉴 맨 아래에 현황판과 일괄 업그레이드 화면을 붙인다. Super admin 만 보인다.
 */

namespace Modules\AgentUpgrade;

use APP;
use CMenu;
use CMenuItem;
use CWebUser;
use Zabbix\Core\CModule;

class Module extends CModule {

	public function init(): void {
		if (CWebUser::getType() != USER_TYPE_SUPER_ADMIN) {
			return;
		}

		$section = APP::Component()->get('menu.main')->find(_('Administration'));

		if ($section !== null) {
			$section->getSubMenu()->add(
				(new CMenuItem('에이전트 업그레이드'))->setSubMenu(new CMenu([
					(new CMenuItem('현황판'))->setAction('agentupgrade.board'),
					(new CMenuItem('일괄 업그레이드'))->setAction('agentupgrade.view')
				]))
			);
		}
	}
}
