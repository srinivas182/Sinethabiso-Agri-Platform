"""No key, password or paper with data of people may stand in this repository, in no version of any file."""
import re, subprocess, sys

KEYS = {
    "a private key": rb"-----BEGIN (?:[A-Z]+ )*PRIVATE KEY-----\s+[A-Za-z0-9+/=]{40}",
    "a key of Amazon": rb"\b(?:AKIA|ASIA)[0-9A-Z]{16}\b",
    "a key of Anthropic or OpenAI": rb"\bsk-[A-Za-z0-9_-]{24,}",
    "a key of GitHub": rb"\b(?:gh[pousr]_[A-Za-z0-9]{30,}|github_pat_[A-Za-z0-9_]{40,})",
    "a key of Google": rb"\bAIza[0-9A-Za-z_-]{35}\b",
    "a key of Slack": rb"\bxox[abprs]-[A-Za-z0-9-]{20,}",
    "a key of Brevo": rb"\bxkeysib-[a-f0-9]{40,}",
    "a key of DigitalOcean": rb"\bdo[opr]_v1_[a-f0-9]{60,}",
    "the key of an installation": rb"APP_KEY=base64:[A-Za-z0-9+/]{43}=",
}
FILES = re.compile(r"(^|/)(\.env(\.(?!example$).*)?|.*\.(pem|key|p12|pfx|jks|keystore|sql\.gz|dump|tshala))$")


def git(*words: str, feed: bytes | None = None) -> bytes:
    return subprocess.run(["git", *words], input=feed, check=True, capture_output=True).stdout


found, names = [], {}
for line in git("rev-list", "--objects", "--all").decode().splitlines():
    number, _, name = line.partition(" ")
    if name:
        names[number] = name
for name in sorted(set(names.values())):
    if FILES.search(name):
        found.append(f"{name}: a file of this kind does not belong here")
kinds = git("cat-file", "--batch-check=%(objectname) %(objecttype) %(objectsize)", feed="\n".join(names).encode()).decode().split("\n")
looked = 0
for line in filter(None, kinds):
    number, kind, size = line.split(" ")
    if kind != "blob" or int(size) > 5_000_000:
        continue
    looked += 1
    text = git("cat-file", "blob", number)
    for what, form in KEYS.items():
        if re.search(form, text):
            found.append(f"{names[number]} ({number[:10]}): {what}")
# Only the place. Never the key itself, because everybody can read what a check writes.
print("\n".join(found) or f"{looked} versions of files, and no key in any of them.")
sys.exit(1 if found else 0)
