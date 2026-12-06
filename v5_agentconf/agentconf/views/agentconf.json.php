<?php
/**
 * agentconf.exec 응답 (layout.json 이 그대로 내보낸다).
 *
 * @var CView $this
 * @var array $data
 */
echo json_encode($data['json'], JSON_UNESCAPED_UNICODE);
