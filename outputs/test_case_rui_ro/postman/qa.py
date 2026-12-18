import argparse
import base64
import concurrent.futures
import hashlib
import json
import math
from pathlib import Path
import secrets
import subprocess
import sys
import threading
import time
from urllib import error, request

HERE = Path(__file__).resolve().parent
KEY = hashlib.sha256(str(HERE).encode()).hexdigest()[:10]
PREFIX = f"vinaclass-qa-{KEY}"
DB = f"{PREFIX}-mysql"
API = f"{PREFIX}-api"
NETWORK = f"{PREFIX}-net"
LABEL = f"vinaclass.qa={KEY}"
COLLECTION = HERE / "VinaClass_RuiRo.postman_collection.json"
COLLECTION_TEMPLATE = HERE / ".collection-template.json"
BACKEND_IMAGE = "vinaclass-backend:local"


def docker(*args, data=None):
    result = subprocess.run(["docker", *args], input=data, capture_output=True)
    if result.returncode != 0:
        raise RuntimeError(result.stderr.decode(errors="replace").strip() or result.stdout.decode(errors="replace").strip())
    return result.stdout


def container_owned(name):
    items = docker("ps", "-a", "--filter", f"label={LABEL}", "--format", "{{.Names}}").decode().splitlines()
    return name in items


def stop():
    for name in [API, DB]:
        if container_owned(name):
            docker("rm", "-fv", name)
    if NETWORK in docker("network", "ls", "--filter", f"label={LABEL}", "--format", "{{.Name}}").decode().splitlines():
        docker("network", "rm", NETWORK)
    COLLECTION.unlink(missing_ok=True)


def php(*args, database="vinaclass_test"):
    if not container_owned(API):
        raise RuntimeError("Run the start command first.")
    return docker("exec", "-e", f"DB_DATABASE={database}", API, "php", *args)


def mysql(db=None, sql=None):
    if not container_owned(DB):
        raise RuntimeError("Run the start command first.")
    args = [] if db is None else [db]
    return docker("exec", "-i", DB, "sh", "-c", 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysql -h127.0.0.1 -uroot "$@"', "mysql", *args, data=sql)


def write_collection(values):
    collection = json.loads(COLLECTION_TEMPLATE.read_text(encoding="utf-8"))
    collection["variable"] = [
        {"key": key, "value": str(value), "type": "string"} for key, value in values.items()
    ]
    COLLECTION.write_text(json.dumps(collection, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")


def start():
    if container_owned(API) or container_owned(DB):
        raise RuntimeError("A QA environment already exists. Keep using it or run stop, then start.")
    docker("image", "inspect", BACKEND_IMAGE)
    db_password = secrets.token_urlsafe(24)
    demo_password = secrets.token_urlsafe(18)
    docker("network", "create", "--label", LABEL, NETWORK)
    try:
        docker("run", "-d", "--name", DB, "--label", LABEL, "--network", NETWORK,
               "--network-alias", "db", "-e", "MYSQL_DATABASE=vinaclass_test",
               "-e", "MYSQL_ROOT_HOST=%", "-e", f"MYSQL_ROOT_PASSWORD={db_password}", "mysql:8.0")
        docker("run", "-d", "--name", API, "--label", LABEL, "--network", NETWORK,
               "-p", "127.0.0.1::80",
               "-e", "APP_ENV=testing", "-e", "APP_DEBUG=false",
               "-e", "APP_KEY=base64:" + base64.b64encode(secrets.token_bytes(32)).decode(),
               "-e", "LOG_CHANNEL=stderr", "-e", "DB_CONNECTION=mysql", "-e", "DB_HOST=db",
               "-e", "DB_DATABASE=vinaclass_test", "-e", "DB_USERNAME=root",
               "-e", f"DB_PASSWORD={db_password}", "-e", "AUTHORIZATION_DRIVER=v2",
               "-e", "AUTHORIZATION_SCHEMA_V2_ENABLED=true", "-e", "MAIL_MAILER=array",
               "-e", "QUEUE_CONNECTION=database", "-e", "BCRYPT_ROUNDS=4",
               "-e", f"JWT_SECRET={secrets.token_urlsafe(48)}",
               "-e", f"DEMO_PASSWORD={demo_password}",
               "--mount", f"type=bind,source={HERE / 'fixture.php'},target=/tmp/qa-fixture.php,readonly",
               BACKEND_IMAGE)
        for _ in range(60):
            try:
                mysql("vinaclass_test", b"SELECT 1;")
                break
            except RuntimeError:
                time.sleep(1)
        php("artisan", "migrate", "--force")
        for seeder in ("RoleSeeder", "FunctionSeeder", "RoleDetailSeeder", "IdentityV2CatalogSeeder"):
            php("artisan", "db:seed", f"--class={seeder}", "--force")
        fixture = json.loads(php("/tmp/qa-fixture.php"))
        port = docker("port", API, "80/tcp").decode().strip().split(":")[-1]
        values = {"apiUrl": f"http://127.0.0.1:{port}/api", "demoPassword": demo_password, **fixture}
        write_collection(values)
        print("API:", values["apiUrl"])
        print("Import:", COLLECTION)
    except BaseException:
        stop()
        raise


def demo_settings():
    if not container_owned(API) or not COLLECTION.exists():
        raise RuntimeError("Run the start command first.")
    values = {item["key"]: item["value"] for item in json.loads(COLLECTION.read_text(encoding="utf-8"))["variable"]}
    port = docker("port", API, "80/tcp").decode().strip().split(":")[-1]
    assert values["apiUrl"] == f"http://127.0.0.1:{port}/api"
    return values


def request_json(api, path, token, method, body):
    headers = {"Accept": "application/json", "Content-Type": "application/json", "Authorization": f"Bearer {token}"}
    data = json.dumps(body).encode()
    req = request.Request(api + path, data=data, headers=headers, method=method)
    started = time.perf_counter()
    try:
        with request.urlopen(req, timeout=45) as response:
            return response.status, json.load(response)["data"], (time.perf_counter() - started) * 1000
    except error.HTTPError as failure:
        raise RuntimeError(f"{path} returned HTTP {failure.code}") from failure


def load(size):
    api = demo_settings()["apiUrl"]
    fixture = json.loads(php("/tmp/qa-fixture.php", "load", str(size)))
    answers = {"answers": [{"question_id": fixture["question"], "answer_id": fixture["answer"]}]}
    concurrent_start = threading.Barrier(size)
    concurrent_submit = threading.Barrier(size)

    def submit(session):
        token = session["token"]
        try:
            concurrent_start.wait(timeout=60)
            _, attempt, _ = request_json(api, "/exam-attempts/start-test", token, "POST", {"exam_id": fixture["exam"]})
            attempt_id = attempt["id"]
            request_json(api, f"/exam-attempts/update-student-test/{attempt_id}", token, "PUT", answers)
            concurrent_submit.wait(timeout=60)
            status, result, duration = request_json(api, f"/exam-attempts/submit-test/{attempt_id}", token, "PUT", answers)
            assert status == 200 and result["examAttempt"]["status"] == "SUBMITTED"
            assert float(result["examAttempt"]["totalScore"]) == 10
            return duration
        except BaseException:
            concurrent_submit.abort()
            raise

    with concurrent.futures.ThreadPoolExecutor(max_workers=size) as pool:
        futures = [pool.submit(submit, session) for session in fixture["sessions"]]
    failures = [str(future.exception()) or type(future.exception()).__name__ for future in futures if future.exception()]
    durations = sorted(future.result() for future in futures if not future.exception())
    exam = int(fixture["exam"])
    rows = mysql("vinaclass_test", f"SELECT COUNT(*) FROM exam_attempts WHERE exam_id={exam} AND status='SUBMITTED' AND total_score=10;".encode()).decode().splitlines()
    db_submitted = int(rows[-1])
    report = {"clients": size, "passed": len(durations), "db_submitted_with_score_10": db_submitted,
              "p95_submit_ms": round(durations[math.ceil(len(durations) * .95) - 1], 1) if durations else None,
              "errors": failures}
    print(json.dumps(report, indent=2))
    if failures or db_submitted != size:
        raise RuntimeError("At least one submission or DB check failed.")


def restore_check():
    demo_settings()
    baseline = json.loads(php("/tmp/qa-fixture.php", "snapshot"))
    dump = docker("exec", DB, "sh", "-c",
                  'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysqldump -uroot --single-transaction --no-tablespaces vinaclass_test')
    db = "vinaclass_restore"
    # Rebuild only the restoration database in the separately labeled QA container.
    mysql(sql=b"DROP DATABASE IF EXISTS vinaclass_restore; CREATE DATABASE vinaclass_restore;")
    mysql(db, dump)
    restored = json.loads(php("/tmp/qa-fixture.php", "snapshot", database=db))
    assert restored == baseline, "Restored data differs from the test backup."
    rollback = php("artisan", "migrate:rollback", "--step=1", "--force", database=db)
    migration = php("artisan", "migrate", "--force", database=db)
    print(rollback.decode().strip())
    print(migration.decode().strip())
    assert b"Rolling back migrations" in rollback, "No migration rolled back on the copy."
    assert b"Running migrations" in migration, "No migration ran on the copy."
    assert json.loads(php("/tmp/qa-fixture.php", "snapshot", database=db)) == baseline
    print(json.dumps({"restore": "PASS", "migration_on_copy": "PASS",
                      "verified_rows": {table: len(rows) for table, rows in baseline.items()}}, indent=2))


def deadline_check():
    demo_settings()
    attempt = int(php("/tmp/qa-fixture.php", "queue-expired"))
    result = php("artisan", "queue:work", "database", "--queue=qa-expired", "--once", "--timeout=30")
    query = f"SELECT status, total_score FROM exam_attempts WHERE id={attempt};"
    row = mysql("vinaclass_test", query.encode()).decode().splitlines()[-1].split("\t")
    assert row[0] == "SUBMITTED" and float(row[1]) == 10, f"Worker did not submit the saved answer: {row}"
    print(result.decode().strip())
    print(f"R03-03 PASS: worker submitted attempt {attempt} with score {row[1]} without a browser request.")


def main():
    parser = argparse.ArgumentParser(description="Isolated VinaClass QA via Docker")
    sub = parser.add_subparsers(dest="command", required=True)
    for action in ("start", "stop", "restore-check", "deadline-check"):
        sub.add_parser(action)
    load_parser = sub.add_parser("load")
    load_parser.add_argument("--clients", type=int, choices=range(2, 101), default=5, metavar="2–100")
    args = parser.parse_args()
    try:
        if args.command == "start":
            start()
        elif args.command == "stop":
            stop()
        elif args.command == "load":
            load(args.clients)
        elif args.command == "deadline-check":
            deadline_check()
        else:
            restore_check()
    except (RuntimeError, AssertionError) as failure:
        print(f"QA failed: {failure}", file=sys.stderr)
        sys.exit(1)



if __name__ == "__main__":
    main()
