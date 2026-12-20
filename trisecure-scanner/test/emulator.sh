#!/bin/bash
# Opens the app on an emulator and checks the home screen, camera, back button and photo picker.
set -eu
P=bb.kyn.trisecure.scanner; mkdir -p shots
adb install -r "$1"
adb push "$2" /sdcard/Pictures/test-code.png
adb shell am broadcast -a android.intent.action.MEDIA_SCANNER_SCAN_FILE -d file:///sdcard/Pictures/test-code.png > /dev/null
for n in $(seq 1 15); do adb shell content query --uri content://media/external/images/media --projection _display_name | grep -q test-code && break; sleep 3; done
adb shell dumpsys package $P | grep -q 'android.permission.INTERNET' && { echo "unexpected INTERNET permission"; exit 1; }
ui(){ for n in 1 2 3 4 5; do adb shell uiautomator dump /sdcard/u.xml >/dev/null 2>&1 && adb exec-out cat /sdcard/u.xml > ui.xml && return 0; sleep 2; done; return 1; }
see(){ for n in $(seq 1 20); do ui && grep -qi -- "$1" ui.xml && { echo "OK: $1"; return 0; }; sleep 3; done; echo "MISSING: $1"; cat ui.xml; adb exec-out screencap -p > shots/fail.png; echo '--- crash buffer'; adb logcat -d -b crash | tail -60; echo '--- app'; adb logcat -d | grep -E "trisecure|FATAL|Fatal signal|has died|lowmemorykiller|cr_|chromium" | grep -v uiautomator | tail -60; echo '--- end'; exit 1; }
tap(){ see "$1"; read -r X Y < <(python3 - "$1" <<'PY'
import re,sys
for n in re.findall(r'<node[^>]*>',open('ui.xml').read()):
    if re.search(r'(text|content-desc)="[^"]*'+re.escape(sys.argv[1]),n,re.I):
        a,b,c,d=map(int,re.search(r'bounds="\[(\d+),(\d+)\]\[(\d+),(\d+)\]"',n).groups());print((a+c)//2,(b+d)//2);break
PY
); adb shell input tap "$X" "$Y"; }
adb shell am start -W -n $P/.MainActivity
see "Scan with my camera"; adb exec-out screencap -p > shots/1-home.png
tap "Scan with my camera"
tap "While using the app"
see "Stop the camera"; sleep 4; adb exec-out screencap -p > shots/2-camera.png
adb shell input keyevent BACK; see "Scan with my camera"
for c in 1 2 3 4; do tap "Scan with my camera"; see "Stop the camera"; sleep 8; tap "Stop the camera"; see "Scan with my camera"; done; echo "OK: camera opened 5 times"
for n in $(seq 1 10); do   # the picker's own list lags behind storage: reopen it until the photo shows
  tap "Use a photo of the code"; sleep 5; ui; grep -q "Photo taken on" ui.xml && break
  adb shell input keyevent BACK; adb shell content call --uri content://media --method scan_volume --arg external_primary > /dev/null 2>&1 || true; sleep 10
done; adb exec-out screencap -p > shots/3-picker.png
tap "Photo taken on"
see "Passport found"; adb exec-out screencap -p > shots/4-passport.png
tap "6-digit KYN PIN"; adb shell input text 246810; adb shell input keyevent ENTER
see "Jane Doe"; adb exec-out screencap -p > shots/5-open.png
adb shell input keyevent BACK; see "Scan with my camera"
echo "ALL PASSED"
