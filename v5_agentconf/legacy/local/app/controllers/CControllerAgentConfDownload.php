<?php
/**
 * 에이전트 설정 일괄 변경 - 5버전 방식(모듈이 안 될 때) 컨트롤러.
 * 실제 코드는 프론트엔드 루트의 agentconf/ 폴더(모듈과 같은 코드)에 있고, 여기서는 이름만 붙인다.
 * 경로: <프론트엔드>/local/app/controllers/  (Zabbix 5.0 이 기본으로 읽는 사용자 폴더)
 */

require_once dirname(__DIR__, 3).'/agentconf/actions/AgentConfDownload.php';

class CControllerAgentConfDownload extends Modules\AgentConf\Actions\AgentConfDownload {
}
