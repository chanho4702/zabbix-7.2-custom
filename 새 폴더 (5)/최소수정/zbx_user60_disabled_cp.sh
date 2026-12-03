#!/bin/sh
# [7.0 최소수정] 5버전 원본에서 7버전에 맞게 바꾼 곳은 "[7.0]" 주석으로 표시

file_path="/usr/lib/zabbix/externalscripts/"
enc_path=$file_path"passwd.txt.enc"
#pass=`cat $enc_path | openssl aes-256-cbc -d -pass file:$file_path.key`
pass=`cat /etc/zabbix/pgpw.enc | openssl aes-256-cbc -d -pass file:/etc/zabbix/.key`
log_date=$(date +"%Y_%m_%d_update")
log_time=$(date +"%Y_%m_%d_%T")
esm_url=https://10.221.29.95/zabbix/api_jsonrpc.php

export PGPASSWORD=`cat /etc/zabbix/pgpw.enc | openssl aes-256-cbc -d -pass file:/etc/zabbix/.key`
# [7.0] 로그인 감사코드 3 -> 8(성공), 9(실패). 5버전 3은 성공·실패를 모두 포함했음.
#       7버전은 없는 계정으로 로그인 실패하면 userid 가 NULL 인 기록이 남는데,
#       NOT IN 목록에 NULL 이 섞이면 결과가 0건이 되므로 userid is not null 을 추가.
# [7.0] users.alias -> users.username
/prod/postgres/bin/psql -U zabbix -h 10.221.36.30 -p 25441 -qAt -c "select userid
                                          from zabbix.users
                                          where userid  not in (select userid
                                                                from zabbix.auditlog
                                                                where action in (8,9) and resourcetype = 0
                                                                  and userid is not null
                                                                group by userid
                                                                having max(clock) > extract(epoch from now() - interval '60 day')::int
                                                               )
          and userid <> 1
          and username in (select resourcename
                            from zabbix.auditlog A
                            where action ='0'
                              and resourcetype =0
                              and clock < extract(epoch from now() - interval '60 day')::int) ;" zabbix > /usr/lib/zabbix/externalscripts/user_disable_list.data

# [7.0] user.login 파라미터 "user" -> "username"
result=`sudo curl -k -X POST $esm_url -d '{"jsonrpc":"2.0","method":"user.login","id":1,"auth":null,"params":{"username":"Admin","password":"'$pass'"}}'  -H 'Content-Type: application/json-rpc' -o 'user_auth.json'`

auth=`sudo jq -r '.result' user_auth.json`
echo "succ ID : $auth"

while read line
do
       echo $line
       result_update=`sudo curl -k -X POST $esm_url -d '{"jsonrpc":"2.0","method":"user.update"
 ,"params":{"userid": '$line',
          "usrgrps":[{"usrgrpid":"12"}]}
 ,"id":"1"
 ,"auth":"'$auth'"
}' -H 'Content-Type: application/json-rpc' -o 'user_up.json'`

  upid=`jq -r '.result.userids[]' user_up.json`

  echo "$log_time|update ID=$upid">>/usr/lib/zabbix/externalscripts/ulog/user_add_$log_date.log

done</usr/lib/zabbix/externalscripts/user_disable_list.data
