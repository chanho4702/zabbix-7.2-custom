#!/bin/sh
##################################################################
#계정관리 시스템 연동받은 zabbix.if_tim_user 데이타를 zabbix API로 등록,삭제함
# [7.0 최소수정] 5버전 원본에서 7버전에 맞게 바꾼 곳은 "[7.0]" 주석으로 표시
##################################################################
file_path="/usr/lib/zabbix/externalscripts/"
data_path="/usr/lib/zabbix/externalscripts/udata"
enc_path=$file_path"passwd.txt.enc"
#ass=`cat $enc_path | openssl aes-256-cbc -d -pass file:$file_path.key`
pass=`cat /etc/zabbix/pgpw.enc | openssl aes-256-cbc -d -pass file:/etc/zabbix/.key`
export PGPASSWORD=`cat /etc/zabbix/pgpw.enc | openssl aes-256-cbc -d -pass file:/etc/zabbix/.key`
log_date=$(date +"%Y_%m_%d_update")
log_time=$(date +"%Y_%m_%d_%T")
esm_url=https://10.221.29.95/zabbix/api_jsonrpc.php
psql_ip=10.221.36.30
# [7.0] 신규 계정 초기 비밀번호. 7버전은 8자 이상이어야 함 (5버전 고정 비밀번호는 7자라 거부됨)
init_pw=''

#zabbix.if_tim_user 테이블의 state(상태):01 complete_yn(완료여부):N 데이타를 조회
# [7.0] alias -> username, type(권한 1/2/3) -> roleid(역할 1/2/3), passwd -> init_pw
/prod/postgres/bin/psql -h $psql_ip -p 25441 -U zabbix -qAt -c "select json_build_object('username',user_id ,'name',user_name,'roleid',user_auth ,'passwd','$init_pw','usrgrps',b.grp)
                                 from IMAONL.if_tim_user A,(select json_agg(jsonb_build_object('usrgrpid','8')) grp) B
                                 where complete_yn='N'
                                   and user_state='00';" zabbix > $data_path/${log_time}_if_tim_add_list.data

#zabbix api 콜하기전 인증값 받기
# [7.0] user.login 파라미터 "user" -> "username"
result=`sudo curl -k -X POST $esm_url -d '{"jsonrpc":"2.0","method":"user.login","id":1,"auth":null,"params":{"username":"Admin","password":"'$pass'"}}'  -H 'Content-Type: application/json-rpc' -o $data_path/user_auth.json`

auth=`sudo jq -r '.result' $data_path/user_auth.json`

echo "succ ID : $auth"
#인증 값과 연동 받은 if_tim_add_list.data 데이타로 API 콜
while read line
do
 echo 'while start'
    echo $line
    result_update=`sudo curl -k -X POST $esm_url -d '{"jsonrpc":"2.0","method":"user.create"
  ,"params":'"$line"'
  ,"id":"1"
  ,"auth":"'$auth'"
 }' -H 'Content-Type: application/json-rpc' -o  $data_path/${log_time}_user_add.json`

  # [7.0] .alias -> .username
  upuserid=`echo $line | jq -r '.username'`

  #err_json=`cat user_add.json`
  echo $upuserid
  upid=`jq -r '.result.userids[]'  $data_path/${log_time}_user_add.json`
  err_json=`cat $data_path/${log_time}_user_add.json`

  echo $upid
  #echo "UPDATE eaonl.if_tim_user SET mod_dt=now(), complete_yn='Y' WHERE user_id='$upuserid';"

  #zabbix 등록 api 호출후 if_tim_user 완료 여부와 수정일자 수정
  if [ ! -z "$upid" ];
  then
      /prod/postgres/bin/psql -h $psql_ip -p 25441 -U zabbix -c "UPDATE IMAONL.if_tim_user SET mod_dt=now(), complete_yn='Y' WHERE user_id='$upuserid';"
  fi

  echo $data_line

  echo "$log_time|update ID=$upid|param=$line|result=$err_json/">>/usr/lib/zabbix/externalscripts/ulog/user_add_$log_date.log
  echo 'while end'
done<$data_path/${log_time}_if_tim_add_list.data


#if_tim_user 연동 받은 값중 상태:99 완료여부:N 인값으로 삭제 데이타파일 생성
# [7.0] zabbix.users.alias -> zabbix.users.username
del_user=`/prod/postgres/bin/psql -h $psql_ip -p 25441 -U zabbix -qAt -c "select json_build_object('zb_user',json_agg(b.userid),
                                'ti_user',replace(json_agg(a.user_id)::text,chr(34),chr(39)))
                        from IMAONL.if_tim_user a,
                             zabbix.users b
                        where a.user_id  = b.username
                          and a.complete_yn='N'
                          and a.user_state='99';"`
zb_users=`echo $del_user | jq -r '.zb_user'`


if [ "$zb_users" != "null" ];
then
    del_userlist=`echo $del_user |  sed 's/[][]//g'`

    ti_users=`echo $del_user | jq -r '.ti_user' | sed  's/[][]//g'`
    zb_users=`echo $del_user | jq -r '.zb_user'`

    echo $ti_users
    echo $zb_users
    #zabbix api user.delete 유저 삭제 api 콜
    # [7.0] 사진상 -o 뒤에서 줄이 끊겨 있어 한 줄로 합침 (끊겨 있으면 curl 이 -o 값 없음 오류로 삭제가 안 됨)
    result_update=`sudo curl -k -X POST $esm_url -d '{"jsonrpc":"2.0","method":"user.delete" ,"params":'"$zb_users"' ,"id":"1" ,"auth":"'$auth'"}' -H 'Content-Type: application/json-rpc' -o $data_path/${log_time}_user_del.json`

    echo "$log_time|update ID=$upid|param=$del_user">>/usr/lib/zabbix/externalscripts/ulog/user_del_$log_date.log

    del_id=`jq -r '.result.userids[]'  $data_path/${log_time}_user_del.json`
    #zabbix.if_tim_user 테이블의 완료여부와 수정일자 수정
    if [ ! -z "$del_id" ];
    then
        /prod/postgres/bin/psql -h $psql_ip -p 25441 -U zabbix -c "UPDATE IMAONL.if_tim_user SET mod_dt=now(), complete_yn='Y' WHERE user_id in ($ti_users);"
    fi

fi



#if_tim_user 연동받은값중 회수여부  grant_yn:Y 사용자 비활성화 그룹으로 이동
# [7.0] zabbix.users.alias -> zabbix.users.username
/prod/postgres/bin/psql -h $psql_ip -p 25441 -U zabbix -qAt -c "select json_build_object('zb_user',b.userid,
                                    'ti_user', a.user_id::text,'grpid',case when a.user_grant_yn='Y' then '12' else '8' end)

                                from IMAONL.if_tim_user a,
                                     zabbix.users b
                               where a.user_id  = b.username
                                 and a.user_grant_yn in('Y','N');" zabbix > $data_path/${log_time}_if_tim_disable_list.data

while read line
do
 echo 'while start'
 di_zb_user=`echo $line | jq -r '.zb_user'`
 di_ti_user=`echo $line | jq -r '.ti_user'`
 di_grpid=`echo $line | jq -r '.grpid'`
    echo $line
    result_update=`sudo curl -k -X POST $esm_url -d '{"jsonrpc":"2.0","method":"user.update"
  ,"params":{"userid": '$di_zb_user',
            "usrgrps":[{"usrgrpid":'$di_grpid'}]}

  ,"id":"1"
  ,"auth":"'$auth'"
  }' -H 'Content-Type: application/json-rpc' -o  $data_path/${log_time}_user_disable.json`

  # [7.0] .alias -> .username (이 값은 아래 주석 처리된 줄에서만 쓰임)
  upuserid=`echo $line | jq -r '.username'`
  upid=`jq -r '.result.userids[]'  $data_path/${log_time}_user_disable.json`
  err_json=`cat $data_path/${log_time}_user_disable.json`

  #echo "UPDATE zabbix.if_tim_user SET mod_dt=now(), complete_yn='Y' WHERE user_id='$upuserid';"

  #zabbix 등록 api 호출후 if_tim_user 완료 여부와 수정일자 수정
  if [ ! -z "$upid" ];
  then
      /prod/postgres/bin/psql -h $psql_ip -p 25441 -U zabbix -c "UPDATE IMAONL.if_tim_user SET mod_dt=now(), user_grant_yn=null WHERE user_id='$di_ti_user';"
  fi

  echo "$log_time|update ID=$upid|param=$line|result=$err_json/">>/usr/lib/zabbix/externalscripts/ulog/user_disable_$log_date.log
  echo 'while end'
done<$data_path/${log_time}_if_tim_disable_list.data
