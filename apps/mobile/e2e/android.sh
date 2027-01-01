#!/usr/bin/env bash
# Opens the real Android app on an emulator. The sign-in page only comes after the locked database has opened.
set -euo pipefail
app=app.tshala.field
adb install -r tshala-field.apk
adb logcat -c
adb shell monkey -p "$app" -c android.intent.category.LAUNCHER 1

sees() {
	for _ in $(seq 1 30); do
		adb shell uiautomator dump /sdcard/page.xml >/dev/null 2>&1 || true
		if adb shell cat /sdcard/page.xml 2>/dev/null | grep -q "$1"; then echo "seen: $1"; return 0; fi
		sleep 3
	done
	echo "never seen: $1"
	adb exec-out screencap -p > shots/android-failed.png
	adb logcat -d | grep -iE "AndroidRuntime|ReactNative|expo|sqlite" | tail -80
	return 1
}
sees "What is your phone number"
adb exec-out screencap -p > shots/android-sign-in.png

# The database on the phone must not be readable without its key.
if adb root >/dev/null 2>&1; then
	sleep 3
	file=$(adb shell "find /data/data/$app -name '*.db'" | head -1 | tr -d '\r')
	test -n "$file"
	start=$(adb shell "head -c 15 '$file'" | tr -d '\0')
	if [ "$start" = "SQLite format 3" ]; then echo "The database is not locked."; exit 1; fi
	echo "The database is locked: $file"
fi

# Closed and opened again: the key and the database still fit.
adb shell am force-stop "$app"
adb shell monkey -p "$app" -c android.intent.category.LAUNCHER 1
sees "What is your phone number"
! adb logcat -d | grep -q "FATAL EXCEPTION.*$app"
