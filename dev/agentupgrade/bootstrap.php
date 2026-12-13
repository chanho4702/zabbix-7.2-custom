<?php
// 시험용 호스트 등록. 여러 번 실행해도 된다.
//   docker run --rm -i --network zbx70agentupgrade_default php:8.2-cli-alpine php < bootstrap.php
function api(string $method, array $params, ?string $auth = null) {
	$r = json_decode(file_get_contents('http://web:8080/api_jsonrpc.php', false, stream_context_create(['http' => [
		'method' => 'POST',
		'header' => "Content-Type: application/json-rpc\r\n".($auth ? "Authorization: Bearer $auth\r\n" : ''),
		'content' => json_encode(['jsonrpc' => '2.0', 'method' => $method, 'params' => $params, 'id' => 1])
	]])), true);
	if (isset($r['error'])) { echo $method.': '.json_encode($r['error'], JSON_UNESCAPED_UNICODE)."\n"; exit(1); }
	return $r['result'];
}
// 처음 띄우면 DB 를 만드는 데 1~2분 걸린다. 로그인이 될 때까지 기다린다.
for ($i = 0; $i < 60; $i++) {
	$r = @file_get_contents('http://web:8080/api_jsonrpc.php', false, stream_context_create(['http' => ['method' => 'POST',
		'header' => 'Content-Type: application/json-rpc',
		'content' => '{"jsonrpc":"2.0","method":"user.login","params":{"username":"Admin","password":"zabbix"},"id":1}'
	]]));
	if ($r && isset(json_decode($r, true)['result'])) { break; }
	sleep(5);
}
$a = api('user.login', ['username' => 'Admin', 'password' => 'zabbix']);
$g = api('hostgroup.get', ['filter' => ['name' => 'AU test']], $a)[0]['groupid'] ?? api('hostgroup.create', ['name' => 'AU test'], $a)['groupids'][0];
// [호스트, 주소, OS 아이템 등록 여부]
foreach ([['au-linux1', 'agent1', 1], ['au-linux2', 'agent2', 0], ['au-linux3', 'agent3', 1], ['au-linux4', 'agent4', 1], ['au-linux5', 'agent5', 1], ['au-linux6', 'agent6', 1],
	['au-owner', 'agent7', 1], ['au-sudo', 'agent8', 1], ['au-rhel8', 'rhel8', 1], ['au-down', 'nowhere', 0]] as [$host, $dns, $item]) {
	if (api('host.get', ['filter' => ['host' => $host]], $a)) { continue; }
	$id = api('host.create', ['host' => $host, 'groups' => [['groupid' => $g]], 'interfaces' => [['type' => 1, 'main' => 1, 'useip' => 0, 'ip' => '', 'dns' => $dns, 'port' => '10050']]], $a)['hostids'][0];
	$if = api('hostinterface.get', ['hostids' => $id], $a)[0]['interfaceid'];
	api('item.create', ['hostid' => $id, 'interfaceid' => $if, 'name' => 'agent.version', 'key_' => 'agent.version', 'type' => 0, 'value_type' => 1, 'delay' => '30s'], $a);
	if ($item) { api('item.create', ['hostid' => $id, 'interfaceid' => $if, 'name' => 'OS', 'key_' => 'system.run[/zabbix/script/OS_VERSION_LINUX.sh,]', 'type' => 0, 'value_type' => 4, 'delay' => '30s'], $a); }
}
if (!api('module.get', ['filter' => ['id' => 'agentupgrade']], $a)) { api('module.create', ['id' => 'agentupgrade', 'relative_path' => 'modules/agentupgrade', 'status' => 1], $a); }
echo "ok\n";
