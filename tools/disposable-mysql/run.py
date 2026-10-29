"""PHVR W0 disposable MySQL acceptance. No existing-target option is provided.

Creates one labelled container with tmpfs data and a dedicated bridge network,
proves identity before DDL, then removes only those resources in finally.
Credentials are freshly generated in memory and never written to evidence.
"""
from __future__ import annotations

import argparse
import hashlib
import json
import os
from pathlib import Path
import secrets
import subprocess
import sys
import time
import traceback

ROOT = Path(__file__).resolve().parents[2]
WORKER = Path(__file__).with_name("worker.php")
IMAGE = "mysql@sha256:0744ee5ef89ce6ccfa13de3e579fe6b9e27f93dd70da9c06d2c908b1b193fb8d"


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--evidence", type=Path, required=True)
    parser.add_argument("--php", default="php")
    opt = parser.parse_args()
    out = opt.evidence.resolve()
    out.mkdir(parents=True, exist_ok=True)
    run_id = secrets.token_hex(8)
    name = "phvr-w0-" + run_id
    cfg = {"disposable": True, "run_id": run_id, "host": "127.0.0.1", "database": "phvr_w0_testing_" + run_id,
           "hostname": name, "username": "phvr_w0", "password": secrets.token_hex(32)}
    evidence = {"task": "PHVR-W0-001", "run_id": run_id, "image": IMAGE, "commands": [], "cases": [], "status": "RUNNING"}
    container_id = None
    network_id = None
    child_env = {k: v for k, v in os.environ.items() if k.upper() in {
        "PATH", "SYSTEMROOT", "WINDIR", "TEMP", "TMP", "USERPROFILE", "COMSPEC", "PATHEXT", "APPDATA", "LOCALAPPDATA"}}

    def save():
        (out / "mysql-acceptance.json").write_text(json.dumps(evidence, indent=2) + "\n", encoding="utf-8")

    def docker(*args, env=None):
        evidence["commands"].append(["docker", *args])
        proc = subprocess.run(["docker", *args], text=True, capture_output=True, env=env, timeout=180)
        if proc.returncode:
            raise RuntimeError("Docker command failed: " + " ".join(args[:2]) + ": " + proc.stderr[-1000:])
        return proc.stdout.strip()

    def call(mode, args=None):
        proc = subprocess.run([opt.php, str(WORKER)], input=json.dumps({"connection": cfg, "mode": mode, "args": args or {}}) + "\n",
                              text=True, capture_output=True, cwd=ROOT, env=child_env, timeout=180)
        lines = [line for line in proc.stdout.splitlines() if line.startswith("{")]
        if not lines:
            raise RuntimeError("PHP worker produced no JSON: " + proc.stderr[-1200:])
        result = json.loads(lines[-1])
        if proc.returncode or not result.get("ok"):
            raise RuntimeError(json.dumps(result))
        return result

    def op(**args):
        return call("operation", args)["result"]

    def pair(label, a, b=None):
        workers = []
        try:
            for args in (a, b or a):
                p = subprocess.Popen([opt.php, str(WORKER)], stdin=subprocess.PIPE, stdout=subprocess.PIPE, stderr=subprocess.PIPE,
                                     text=True, cwd=ROOT, env=child_env)
                p.stdin.write(json.dumps({"connection": cfg, "mode": "worker", "args": args}) + "\n")
                p.stdin.flush()
                workers.append(p)
            # Each worker establishes its own PDO connection, then waits for GO.
            ready = [json.loads(p.stdout.readline()) for p in workers]
            assert all(r.get("ready") for r in ready), ready
            assert ready[0]["pid"] != ready[1]["pid"] and ready[0]["connection_id"] != ready[1]["connection_id"]
            for p in workers:
                p.stdin.write("GO\n")
                p.stdin.flush()
            result = []
            for p in workers:
                stdout, stderr = p.communicate(timeout=45)
                assert p.returncode == 0, stderr
                result.append(json.loads(stdout.strip().splitlines()[-1]))
            overlap = min(r["finished_at"] for r in result) - max(r["started_at"] for r in result)
            assert overlap > 0, "Processes did not overlap"
            entry = {"name": label, "barrier": "both PDO connections ready, stdin GO released to both", "overlap_seconds": overlap, "workers": result}
            evidence["cases"].append(entry)
            save()
            print(label + ": two distinct PIDs/connections overlapped", flush=True)
            return result
        finally:
            for p in workers:
                if p.poll() is None:
                    p.kill()
                    p.wait()

    def both_same(result, key="id"):
        assert all(r["ok"] for r in result), result
        assert result[0]["result"][key] == result[1]["result"][key], result
        assert result[0]["result"] == result[1]["result"], "Concurrent retries returned different official facts"
        return result[0]["result"]

    def inspect(user):
        return call("inspect", {"user_id": user})["tables"]

    try:
        evidence["docker_server"] = json.loads(docker("version", "--format", "{{json .Server}}"))
        network_id = docker("network", "create", "--driver", "bridge", "--opt", "com.docker.network.bridge.enable_icc=false", "--label", "phvr.task=PHVR-W0-001", "--label", "phvr.disposable=true", name)
        container_env = dict(os.environ, MYSQL_ROOT_PASSWORD=secrets.token_hex(32), MYSQL_DATABASE=cfg["database"],
                             MYSQL_USER=cfg["username"], MYSQL_PASSWORD=cfg["password"])
        container_id = docker("run", "-d", "--name", name, "--hostname", name, "--network", name,
                              "--label", "phvr.task=PHVR-W0-001", "--label", "phvr.disposable=true", "--label", "phvr.run=" + run_id,
                              "--tmpfs", "/var/lib/mysql:rw,nosuid,size=1g", "-p", "127.0.0.1::3306",
                              "-e", "MYSQL_ROOT_PASSWORD", "-e", "MYSQL_DATABASE", "-e", "MYSQL_USER", "-e", "MYSQL_PASSWORD", IMAGE, env=container_env)
        # Inspect only the fields needed to prove isolation; never print Config.Env.
        info = json.loads(docker("inspect", "--format", '{{json .HostConfig}}', container_id))
        labels = json.loads(docker("inspect", "--format", '{{json .Config.Labels}}', container_id))
        mounts = json.loads(docker("inspect", "--format", '{{json .Mounts}}', container_id))
        ports = json.loads(docker("inspect", "--format", '{{json .NetworkSettings.Ports}}', container_id))
        assert labels["phvr.run"] == run_id and labels["phvr.disposable"] == "true"
        assert not info.get("Binds") and all(m["Type"] == "tmpfs" for m in mounts)
        assert "/var/lib/mysql" in info["Tmpfs"] and info["NetworkMode"] == name
        check_network = json.loads(docker("network", "inspect", "--format", '{{json .Containers}}', network_id))
        assert set(check_network) == {container_id}, "Unexpected container on disposable network"
        binding = ports["3306/tcp"][0]
        assert binding["HostIp"] == "127.0.0.1"
        cfg["port"] = int(binding["HostPort"])
        evidence["isolation"] = {"container_id": container_id, "network_id": network_id, "dedicated_network": True, "network_members": list(check_network), "inter_container_communication": False,
            "labels": labels, "tmpfs": info["Tmpfs"], "mounts": mounts, "host_ip": binding["HostIp"], "host_port": cfg["port"],
            "hostname": name, "database": cfg["database"], "credentials": "fresh synthetic random, never archived", "host_data_mounts": False}
        save()
        deadline = time.monotonic() + 100
        while True:
            try:
                probe = call("probe")
                break
            except RuntimeError:
                if time.monotonic() > deadline:
                    raise
                time.sleep(1)
        cfg["server_uuid"] = probe["identity"]["server_uuid"]
        evidence["isolation"]["database_probe"] = probe
        save()
        print("Disposable identity proven; empty schema; " + probe["identity"]["version"], flush=True)
        evidence["migration"] = call("migrate")
        save()
        print("Migration rehearsal and preserved legacy facts: PASS", flush=True)
        evidence["version_identity"] = call("version_identity")
        save()
        print("W1 published identity and one-time session link on disposable MySQL: PASS", flush=True)
        fixture = call("fixtures")
        evidence["fixture"] = fixture
        user = fixture["user_id"]
        aid = fixture["assessment_id"]
        scenes = fixture["scene_ids"]
        start = {"op": "assessment_start", "user_id": user, "assessment_id": aid}
        first = both_same(pair("assessment concurrent START", start))
        again = op(**start)
        assert first == again
        state = inspect(user)
        assert len(state["assessment_attempts"]) == 1
        assert len([s for s in state["assessment_question_snapshots"] if s["assessment_attempt_id"] == first["id"]]) == 2
        def answers(attempt, correct):
            return [{"question_id": s["question_id"], "option_id": next(o["id"] for o in s["options"] if bool(o["is_correct"]) == correct)} for s in attempt["snapshots"]]
        submit = {"op": "assessment_submit", "attempt_id": first["id"], "answers": answers(first, False)}
        result = both_same(pair("assessment identical concurrent SUBMIT zero score", submit))
        assert result["score"] == 0 and result["passed"] is False and result["status"] == "failed"
        state = inspect(user)
        assert len(state["user_answers"]) == 2 and len(state["user_training_progress"]) == 1
        assert state["user_training_progress"][0]["vr_status"] == "available"
        assert op(**submit) == result
        retake = both_same(pair("assessment finalized retake START", start))
        assert retake["id"] != first["id"] and retake["attempt_number"] == 2
        conflict = pair("assessment conflicting concurrent SUBMIT",
                        {"op": "assessment_submit", "attempt_id": retake["id"], "answers": answers(retake, True)},
                        {"op": "assessment_submit", "attempt_id": retake["id"], "answers": answers(retake, False)})
        assert sum(r["ok"] for r in conflict) == 1 and [r["status"] for r in conflict if not r["ok"]] == [409]
        state = inspect(user)
        assert len(state["user_answers"]) == 4 and len(state["user_training_progress"]) == 1
        winner_index = next(i for i, r in enumerate(conflict) if r["ok"])
        winner = conflict[winner_index]["result"]
        persisted = next(a for a in state["assessment_attempts"] if a["id"] == retake["id"])
        assert persisted["submission_fingerprint"] == winner["fingerprint"] and persisted["score"] == winner["score"]
        expected_answers = answers(retake, winner_index == 0)
        assert sorted((a["question_id"], a["option_id"]) for a in state["user_answers"] if a["assessment_attempt_id"] == retake["id"]) == sorted((a["question_id"], a["option_id"]) for a in expected_answers)
        evidence["constraints"] = call("constraints", {"attempt_id": first["id"], "user_id": user})
        rollback_attempt = op(**start)
        before_rollback = inspect(user)
        rollback = pair("assessment transaction rollback after progress write", {"op": "assessment_submit_rollback", "attempt_id": rollback_attempt["id"], "answers": answers(rollback_attempt, False)})
        assert all(not r["ok"] and r["message"] == "Synthetic failure after assessment progress write." for r in rollback)
        assert inspect(user) == before_rollback
        op(op="assessment_submit", attempt_id=rollback_attempt["id"], answers=answers(rollback_attempt, False))
        vrstart = {"op": "vr_start", "user_id": user, "scene_id": scenes[0]}
        session = both_same(pair("VR empty-session concurrent START", vrstart))
        sid = session["id"]
        step = {"op": "step", "user_id": user, "session_id": sid, "slug": "A", "score": 0}
        both_same(pair("VR duplicate STEP conflicting telemetry", step, dict(step, score=100)), "completion_id")
        before = inspect(user)
        assert len([r for r in before["vr_step_completions"] if r["vr_session_id"] == sid]) == 1
        assert len([r for r in before["vr_session_events"] if r["vr_session_id"] == sid and r["event_category"] == "step_complete"]) == 1
        both_same(pair("VR concurrent RESUME keeps accepted evidence", vrstart))
        assert inspect(user) == before
        finish = {"op": "finish", "user_id": user, "session_id": sid, "telemetry": {"total_score": 100, "steps_completed": 999}}
        incomplete = pair("VR incomplete concurrent FINISH fails closed", finish)
        assert all(not r["ok"] and r["status"] == 422 for r in incomplete)
        assert inspect(user) == before
        both_same(pair("VR duplicate final STEP", dict(step, slug="B")), "completion_id")
        before_rollback = inspect(user)
        rollback = pair("VR transaction rollback after progress write", dict(finish, op="finish_rollback"))
        assert all(not r["ok"] and r["message"] == "Synthetic failure after VR progress write." for r in rollback)
        assert inspect(user) == before_rollback
        finish_pair = pair("VR concurrent FINISH conflicting telemetry", finish, dict(finish, telemetry={"total_score": 0}))
        final = both_same(finish_pair, "session_id")
        assert final["completion_verified"] is True and final["total_score"] is None
        before = inspect(user)
        finish_winner = min(range(2), key=lambda i: finish_pair[i]["first_lock"]["acquired_at"])
        expected_telemetry = finish["telemetry"] if finish_winner == 0 else {"total_score": 0}
        stored_session = next(s for s in before["vr_sessions"] if s["id"] == sid)
        assert json.loads(stored_session["summary_json"])["client_completion_telemetry"] == expected_telemetry
        assert op(**finish) == final and inspect(user) == before
        denied = pair("VR evidence after finalization rejected", step)
        assert all(not r["ok"] and r["status"] == 422 for r in denied)
        assert inspect(user) == before
        old = op(**vrstart)
        replace = pair("VR competing explicit REPLACEMENT",
                       dict(vrstart, scene_id=scenes[1], replace_id=old["id"]), dict(vrstart, scene_id=scenes[2], replace_id=old["id"]))
        assert sum(r["ok"] for r in replace) == 1 and [r["status"] for r in replace if not r["ok"]] == [409]
        current = next(r["result"] for r in replace if r["ok"])
        state = inspect(user)
        assert len([s for s in state["vr_sessions"] if s["session_status"] in ["starting", "playing"]]) == 1
        assert next(s for s in state["vr_sessions"] if s["id"] == old["id"])["session_status"] == "interrupted"
        op(op="interrupt", user_id=user, session_id=current["id"])
        queststart = dict(vrstart, device_id=fixture["device_id"])
        quest = both_same(pair("Quest-device concurrent START", queststart))
        both_same(pair("Quest-device concurrent RESUME", queststart))
        qstep = {"op": "step", "user_id": user, "session_id": quest["id"], "device_id": fixture["device_id"], "slug": "A"}
        op(**qstep)
        qfinish = {"op": "finish", "user_id": user, "session_id": quest["id"], "device_id": fixture["device_id"]}
        race = pair("VR last STEP versus FINISH", dict(qstep, slug="B"), qfinish)
        assert race[0]["ok"] and (race[1]["ok"] or race[1]["status"] == 422)
        completed = op(**qfinish)
        assert completed["completion_verified"] and completed["total_score"] is None
        final_state = inspect(user)
        assert len(final_state["user_training_progress"]) == 1
        assert all(s["total_score"] is None for s in final_state["vr_sessions"] if s["completion_verified_at"])
        answer_keys = [(a["assessment_attempt_id"], a["question_id"]) for a in final_state["user_answers"]]
        assert len(answer_keys) == len(set(answer_keys)) == 6
        current_session_ids = {s["id"] for s in final_state["vr_sessions"]}
        step_keys = [(s["vr_session_id"], s["scene_step_id"]) for s in final_state["vr_step_completions"] if s["vr_session_id"] in current_session_ids]
        assert len(step_keys) == len(set(step_keys)) == 4
        evidence["final_synthetic_facts"] = final_state
        evidence["assertions"] = {"no_duplicate_official_answers": True, "no_duplicate_accepted_step_or_event": True,
            "no_duplicate_progress": True, "immutable_finalized_facts": True, "assessment_zero_preserved": True, "vr_score_null_no_fallback": True,
            "concurrent_retry_full_result_equal": True, "failed_transaction_no_partial_facts_or_progress": True}
        evidence["status"] = "PASS"
        print("MYSQL ACCEPTANCE PASS", flush=True)
        return 0
    except Exception as exc:
        evidence["status"] = "FAIL"
        evidence["failure"] = (str(exc) or type(exc).__name__).replace(cfg["password"], "[redacted]")
        evidence["failure_location"] = [{"file": Path(frame.filename).name, "line": frame.lineno} for frame in traceback.extract_tb(exc.__traceback__)]
        print("MYSQL ACCEPTANCE FAIL: " + evidence["failure"], flush=True)
        return 1
    finally:
        if container_id:
            labels = json.loads(docker("inspect", "--format", '{{json .Config.Labels}}', container_id))
            if labels.get("phvr.run") == run_id and labels.get("phvr.disposable") == "true":
                docker("rm", "-f", "-v", container_id)
                evidence["cleanup_container"] = "removed exact newly-created labelled container and its ephemeral volumes"
        if network_id:
            docker("network", "rm", network_id)
            evidence["cleanup_network"] = "removed exact newly-created dedicated network"
        save()


if __name__ == "__main__":
    sys.exit(main())
