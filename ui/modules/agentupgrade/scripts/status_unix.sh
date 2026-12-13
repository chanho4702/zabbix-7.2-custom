# 진행 확인 (리눅스, AIX): 상태와 로그 끝부분을 읽는다.
cd '{{DIR}}' && echo "AU_STATUS=`cat status`" && tail -n 40 log 2>/dev/null
