#!/bin/bash
# 코어 표 확인용: 전체 표의 정의와 줄 수. 실행 전후를 diff 로 비교한다.
docker compose exec -T db psql -U zabbix zabbix -Atc "select table_name||' '||column_name||' '||data_type from information_schema.columns where table_schema='public' order by 1"
docker compose exec -T db psql -U zabbix zabbix -Atc "select table_name||' rows '||(xpath('/row/c/text()', query_to_xml('select count(*) c from '||table_name, false, true, '')))[1] from information_schema.tables where table_schema='public' order by 1"
