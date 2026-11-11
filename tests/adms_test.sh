#!/usr/bin/env bash
# Pretends to be a ZKTeco terminal talking to a running copy of the platform (php -S 127.0.0.1:8099 ...).
# bash tests/adms_test.sh [base-url] [database]    needs curl and the mysql client of XAMPP.

BASE=${1:-http://127.0.0.1:8099}
DB=${2:-working_test}
MYSQL=${MYSQL:-/c/xampp/mysql/bin/mysql.exe}
q() { "$MYSQL" -u root "$DB" -N -B -e "$1"; }
pass=0; fail=0
ok() { if [ "$2" = "$3" ]; then pass=$((pass+1)); echo "  ok   $1"; else fail=$((fail+1)); echo "  FAIL $1   got [$2] want [$3]"; fi; }

echo "== by default a new terminal waits for approval (a stranger on the network cannot punch)"
SN0="STRANGER$RANDOM"
curl -s "$BASE/iclock/cdata?SN=$SN0" > /dev/null
ok "not approved by itself" "$(q "SELECT approved FROM devices WHERE serial='$SN0'")" "0"
code=$(printf "1	$(date +%Y-%m-%d) 08:00:00	0	1	0
" | curl -s -o /dev/null -w "%{http_code}" -X POST --data-binary @- "$BASE/iclock/cdata?SN=$SN0&table=ATTLOG")
ok "its punches are refused (403)" "$code" "403"
q "DELETE FROM devices WHERE serial='$SN0'"
# the rest of this test pretends to be a terminal the administrator has allowed: the option "approve terminals of the local network by themselves" is switched on
q "REPLACE INTO settings (k, v) VALUES ('auto_approve_devices', '1')"

SN="TEST$RANDOM"
echo "== a new terminal says hello (serial $SN)"
body=$(curl -s "$BASE/iclock/cdata?SN=$SN&options=all&pushver=2.4.1&language=69")
ok "options reply starts correctly" "$(echo "$body" | head -1 | tr -d '\r')" "GET OPTION FROM: $SN"
ok "first time: send the whole history" "$(echo "$body" | grep -c 'ATTLOGStamp=None')" "1"
ok "device registered" "$(q "SELECT COUNT(*) FROM devices WHERE serial='$SN'")" "1"
ok "device auto-approved (local network)" "$(q "SELECT approved FROM devices WHERE serial='$SN'")" "1"

echo "== it sends punches"
today=$(date +%Y-%m-%d)
yesterday=$(date -d "yesterday" +%Y-%m-%d 2>/dev/null || date -v-1d +%Y-%m-%d)
before=$(q "SELECT COUNT(*) FROM punches")
rep=$(printf "1\t$yesterday 06:10:00\t0\t1\t0\n1\t$yesterday 06:10:30\t0\t1\t0\n3\t$yesterday 06:15:00\t0\t15\t0\n9999\t$yesterday 06:20:00\t0\t1\t0\n" | curl -s -X POST --data-binary @- "$BASE/iclock/cdata?SN=$SN&table=ATTLOG&Stamp=777")
ok "server answers OK: n" "$(echo "$rep" | tr -d '\r\n')" "OK: 4"
after=$(q "SELECT COUNT(*) FROM punches")
ok "4 punches stored" "$((after-before))" "4"
ok "unknown device number stored without employee" "$(q "SELECT COUNT(*) FROM punches WHERE device_user_id='9999' AND employee_id IS NULL")" "1"
ok "device counters updated" "$(q "SELECT punches_total FROM devices WHERE serial='$SN'")" "4"
ok "stamp remembered" "$(q "SELECT att_stamp FROM devices WHERE serial='$SN'")" "777"
body=$(curl -s "$BASE/iclock/cdata?SN=$SN&options=all")
ok "next hello resumes from the stamp" "$(echo "$body" | grep -c 'ATTLOGStamp=777')" "1"
ok "face method recorded" "$(q "SELECT method FROM punches WHERE device_user_id='3' AND device_id=(SELECT id FROM devices WHERE serial='$SN') ORDER BY id DESC LIMIT 1")" "face"

echo "== the same punches again (the terminal resends when it does not hear back)"
before=$(q "SELECT COUNT(*) FROM punches")
printf "1\t$yesterday 06:10:00\t0\t1\t0\n3\t$yesterday 06:15:00\t0\t15\t0\n" | curl -s -X POST --data-binary @- "$BASE/iclock/cdata?SN=$SN&table=ATTLOG&Stamp=777" > /dev/null
ok "no duplicates" "$(( $(q "SELECT COUNT(*) FROM punches") - before ))" "0"

echo "== the daily result was recalculated from the device punches"
ok "employee 3 has a row yesterday" "$(q "SELECT COUNT(*) FROM attendance_days WHERE employee_id=(SELECT id FROM employees WHERE code='3') AND work_date='$yesterday'")" "1"

echo "== people the terminal knows"
printf "USER PIN=88\tName=Ali Test\tPri=0\tPasswd=\tCard=555\tGrp=1\n" | curl -s -X POST --data-binary @- "$BASE/iclock/cdata?SN=$SN&table=OPERLOG&Stamp=9999" > /dev/null
ok "person stored for one-click creation" "$(q "SELECT name FROM device_users WHERE device_user_id='88'")" "Ali Test"

echo "== a terminal that is NOT approved keeps its data (403) and nothing is stored"
q "UPDATE settings SET v='0' WHERE k='auto_approve_devices'" >/dev/null
q "INSERT INTO settings (k,v) VALUES ('auto_approve_devices','0') ON DUPLICATE KEY UPDATE v='0'" >/dev/null
SN2="NEW$RANDOM"
curl -s "$BASE/iclock/cdata?SN=$SN2&options=all" > /dev/null
ok "registered but waiting" "$(q "SELECT approved FROM devices WHERE serial='$SN2'")" "0"
before=$(q "SELECT COUNT(*) FROM punches")
code=$(printf "1\t$yesterday 07:00:00\t0\t1\t0\n" | curl -s -o /dev/null -w "%{http_code}" -X POST --data-binary @- "$BASE/iclock/cdata?SN=$SN2&table=ATTLOG&Stamp=1")
ok "POST refused with 403" "$code" "403"
ok "nothing stored" "$(( $(q "SELECT COUNT(*) FROM punches") - before ))" "0"
q "UPDATE devices SET approved=1 WHERE serial='$SN2'" >/dev/null
code=$(printf "1\t$yesterday 07:00:00\t0\t1\t0\n" | curl -s -o /dev/null -w "%{http_code}" -X POST --data-binary @- "$BASE/iclock/cdata?SN=$SN2&table=ATTLOG&Stamp=1")
ok "after approval the same data is accepted" "$code" "200"
q "UPDATE settings SET v='1' WHERE k='auto_approve_devices'" >/dev/null

echo "== bad calls"
ok "no serial number -> 400" "$(curl -s -o /dev/null -w '%{http_code}' "$BASE/iclock/cdata")" "400"
ok "serial with strange characters is cleaned" "$(curl -s -o /dev/null -w '%{http_code}' "$BASE/iclock/cdata?SN=%3Cscript%3E")" "200"
ok "getrequest answers OK" "$(curl -s "$BASE/iclock/getrequest?SN=$SN" | tr -d '\r\n')" "OK"
ok "no SQL injection through the serial" "$(curl -s -o /dev/null -w '%{http_code}' "$BASE/iclock/cdata?SN=x'%20OR%201=1--")" "200"
ok "devices table still intact" "$(q "SELECT COUNT(*) > 0 FROM devices")" "1"

echo; echo "$pass passed, $fail failed"
[ "$fail" -eq 0 ]
