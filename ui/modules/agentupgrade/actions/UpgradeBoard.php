<?php declare(strict_types = 0);
/*
 * 현황판. 사용 중인 호스트 전체를 불러와 전환율, 단계별 현황, OS 별 현황, 호스트 목록을 보여 준다.
 * 데이터와 호스트 목록은 일괄 업그레이드 화면과 같은 것을 쓴다.
 */

namespace Modules\AgentUpgrade\Actions;

class UpgradeBoard extends UpgradeView {

	protected const BOARD = true;
}
