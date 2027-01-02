#!/usr/bin/env bash
# The whole life of a customer with real containers, in the checks on GitHub. The platform of our own team runs already (port 18443).
set -euo pipefail
here="$(pwd)" work="$(mktemp -d)" green=/tmp/green
say() { echo; echo "######## $*"; }
hq() { docker compose exec -T -e XDG_CONFIG_HOME=/tmp web php artisan "$@"; }
care() { sudo env TSHALA_HOME=$green $green/tshala "$@"; }
at() { sudo env TSHALA_IMAGE="$(sudo cat $green/current)" COMPOSE_PROJECT_NAME=green HTTP_PORT=28080 HTTPS_PORT=28443 docker compose --project-directory $green -f $green/compose.yml --env-file $green/.env exec -T -e XDG_CONFIG_HOME=/tmp web php artisan "$@"; }
is() { [ "$1" = "$2" ] || { echo "WRONG, $3: \"$1\" and not \"$2\""; exit 1; }; echo "ok: $3"; }
build() { curl -fsSk --resolve green.localhost:28443:127.0.0.1 https://green.localhost:28443/status | jq -r .build; }
last() { sudo jq -r "$1" $green/state/last.json; }

say "Three packages: two good ones, and one without its front door"
docker run -d --name registry -p 5000:5000 registry:2 >/dev/null
cd "$work"
printf 'FROM tshala:check\nENV APP_BUILD=two\n' > two
printf 'FROM tshala:check\nENV APP_BUILD=three\nUSER root\nRUN rm /app/public/frankenphp-worker.php\nUSER tshala\n' > three
docker tag tshala:check localhost:5000/tshala:check
for n in two three; do docker buildx build --builder default -q -t "localhost:5000/tshala:$n" -f $n . >/dev/null; done
declare -A image
for n in check two three; do docker push -q "localhost:5000/tshala:$n" >/dev/null; image[$n]="$(docker inspect --format '{{index .RepoDigests 0}}' "localhost:5000/tshala:$n")"; done
echo "${image[@]}"

say "A person makes a key and signs"
mkdir trust && NO_LOCK=1 "$here/make-release.sh" key "$work/asha" && cp asha.pem trust/
echo "Small things are better." > notes
release() { TRUST="$work/trust" "$here/make-release.sh" make "$1" "${image[$2]}" "$2" notes > draft && "$here/make-release.sh" sign draft asha asha.key > "$1.json"; }
release 0.22.1 check; release 0.22.2 two; release 0.22.3 three; release 0.22.4 two
cd "$here"
hq tshala:hq on
hq tshala:hq key asha Asha < "$work/asha.pem"
give() { hq tshala:hq release < "$work/$1.json" && hq tshala:hq step "$1"; }
give 0.22.1

say "A fresh server, with the one line from the page"
code="$(hq tshala:hq customer 'Green Valley' green.localhost test | tail -1 | tr -d '\r')"
curl -fsSk "https://localhost:18443/install/$code" > "$work/install.sh"
sudo mkdir -p /tmp/elsewhere
sudo env TSHALA_TOOLS_READY=1 TSHALA_HOME=$green CARE_CURL=-k BACKUP_TO=/tmp/elsewhere \
	CARE_MORE=$'CARE_CURL=-k\nCOMPOSE_PROJECT_NAME=green\nHTTP_PORT=28080\nHTTPS_PORT=28443' bash "$work/install.sh"
is "$(build)" check "the new customer answers"
is "$(last .result)" "done" "the first version is in"
is "$(docker compose exec -T db psql -qAtU tshala tshala -c "SELECT state FROM platform_customers WHERE address = 'green.localhost'")" good "our team sees that it works"

say "An update"
give 0.22.2; care update
is "$(build)" two "the new version runs"

say "A broken release goes back by itself"
give 0.22.3; care update || true
is "$(last '.result + " " + .why')" "back answer" "it went back"
is "$(build)" two "the version from before runs"

say "A forged release"
hq tinker --execute '$r = Modules\PlatformHq\Release::where("version", "0.22.3")->sole(); $m = json_decode(base64_decode($r->manifest), true); $m["number"] = 99000000; $r->update(["number" => 99000000, "manifest" => base64_encode(json_encode($m))]);'
care update || true
is "$(last '.result + " " + .why')" "refused signature" "nobody signed it, so nothing was touched"
is "$(build)" two "the same version runs"

say "A farmer, a backup, and then the farmer wants to be forgotten"
at tinker --execute '$w = App\Platform\People\Area::nation()->addBelow("P")->addBelow("R")->addBelow("W"); $u = App\Models\User::create(["name" => "Officer", "email" => "o@example.com", "password" => "a-long-test-password"]); foreach (["Nomsa", "Jabu"] as $n) { app(Modules\Farmers\Farmers::class)->add($u, $w, ["name" => $n, "phone" => null, "farms" => ["eggs"], "face" => 1, "adults" => 1, "children" => 0], []); } Storage::put("photo.txt", "a photo");'
care backup; care practice
is "$(sudo jq -r '"\(.ok) \(.from) \(.proof.farmers)"' $green/state/practice.json)" "true elsewhere 2" "the copy from elsewhere was opened and read"
old="$(sudo sh -c "ls $green/backups/*.tshala" | tail -1)"
at tinker --execute 'DB::transaction(fn () => app(App\Platform\Privacy\PersonData::class)->erase(Modules\Farmers\Farmer::where("name", "Nomsa")->sole()->id)); Modules\Farmers\Farmer::where("name", "Jabu")->update(["name" => "A mistake"]); Storage::delete("photo.txt");'
care restore "$old" --yes
is "$(at tinker --execute 'echo Modules\Farmers\Farmer::orderBy("name")->pluck("name")->join(", ");' | tail -1 | tr -d '\r')" "Forgotten farmer, Jabu" "Jabu is back, and Nomsa stays forgotten"
is "$(at tinker --execute 'echo Storage::get("photo.txt");' | tail -1 | tr -d '\r')" "a photo" "the photo is back"

say "A stolen main key"
before="$(sudo grep '^APP_KEY=' $green/.env)"
# Something must be locked and sealed, or this proves nothing.
at tinker --execute '$f = Modules\Farmers\Farmer::where("name", "Jabu")->sole(); $f->update(["id_number" => "8001015009087", "id_hash" => Modules\Farmers\IdNumber::hash("8001015009087")]); $s = app(App\Platform\History\Seals::class); $s->close(now()); $s->add();'
care new-key --yes | tee "$work/moved"
grep -q '^farmers: 1$' "$work/moved" && grep -qE '^history_seals: [1-9]' "$work/moved" || { echo "WRONG: nothing was locked again"; exit 1; }
[ "$before" != "$(sudo grep '^APP_KEY=' $green/.env)" ] || { echo "WRONG: the key is the same"; exit 1; }
is "$(sudo grep -c '^APP_PREVIOUS_KEYS=.' $green/.env || true)" 0 "the old key is gone"
is "$(at tshala:proof | tail -1 | tr -d '\r' | jq -r '"\(.ok) \(.broken)"')" "true 0" "the history is whole with the new key"
is "$(at tinker --execute 'echo Modules\Farmers\Farmer::where("id_hash", Modules\Farmers\IdNumber::hash("8001015009087"))->sole()->id_number;' | tail -1 | tr -d '\r')" 8001015009087 "the ID number is found and read with the new key"
is "$(build)" two "the pages answer"

say "The regular round finds nothing to do, and says hello"
care round
is "$(docker compose exec -T db psql -qAtU tshala tshala -c "SELECT (facts->>'number') FROM platform_customers WHERE address = 'green.localhost'")" 22002 "our team knows the version"
echo; echo "All good."
