"""Exercise the actual shell scripts in isolation, with no network or real inbox."""

import json
import os
from pathlib import Path
import shutil
import subprocess
import tempfile
import unittest
from unittest.mock import patch
from io import BytesIO
import sys

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
import populate
import fetchmail


class FirstRun(unittest.TestCase):
    def test_start_now(self):
        with tempfile.TemporaryDirectory() as tmp:
            inbox = Path(tmp) / "inbox"
            state = inbox / ".state.json"
            config = dict(IMAP_HOST="example.org", IMAP_USER="test", IMAP_PASSWORD="fake")
            with patch.multiple(fetchmail, OUT=inbox, STATE=state, load_env=lambda: config), \
                    patch.object(sys, "argv", ["fetchmail.py", "--start-now"]), \
                    patch.object(fetchmail.imaplib, "IMAP4_SSL") as connect:
                mailbox = connect.return_value
                mailbox.select.return_value = ("OK", [])
                mailbox.response.return_value = ("UIDVALIDITY", [b"42"])
                mailbox.uid.return_value = ("OK", [b"1 5 9"])
                self.assertEqual(fetchmail.main(), 0)
                mailbox.uid.assert_called_once_with("SEARCH", None, "ALL")
                self.assertEqual(json.loads(state.read_text()), {"uidvalidity": "42", "last_uid": 9})
                self.assertEqual((inbox / ".processed").read_text(), "")
                self.assertEqual(fetchmail.main(), 1)
                connect.assert_called_once()


class Workflow(unittest.TestCase):
    def setUp(self):
        temp = tempfile.TemporaryDirectory()
        self.addCleanup(temp.cleanup)
        self.root = Path(temp.name)
        for directory in ("lib", "scripts"):
            shutil.copytree(directory, self.root / directory)
        for name in ("lib.php", "deploy.sh", "populate.md"):
            shutil.copy(name, self.root)
        (self.root / "readme.md").write_text(
            "## Sources to check\n- Talks (example): https://example.org/talks\n"
            "## Other\n- Ignore: https://other.example.org/\n"
        )
        (self.root / "inbox/example").mkdir(parents=True)
        self.processed = self.root / "inbox/.processed"
        (self.root / "events").mkdir()
        self.event = self.root / "events/sample.json"
        self.event.write_text('{"title":"Test","date":"2026-01-01"}')
        stub = self.root / "rsync"
        stub.write_text('#!/bin/sh\nprintf "%s\\n" "$@" > rsync.args\n')
        stub.chmod(0o755)
        (self.root / "inbox/example/message.txt").write_text(
            "From: private@example.org\nSubject: Seminar\n\nTalk at 10:00"
        )
        self.addCleanup(os.chdir, Path.cwd())
        os.chdir(self.root)
        env = patch.object(populate, "load_env", return_value={"MISTRAL_API_KEY": "fake"})
        env.start()
        self.addCleanup(env.stop)
        network = patch.object(populate, "urlopen", side_effect=self.respond)
        network.start()
        self.addCleanup(network.stop)
        self.finish = "stop"
        self.changes = [{"id": "2099-01-01-test", "fields": {"date": "2099-01-01", "title": "Test"}}]

    def respond(self, request, timeout):
        if request.full_url == "https://example.org/talks":
            response = BytesIO(b"<p>Seminar</p>")
            from email.message import Message
            response.headers = Message()
            return response
        self.assertEqual(request.full_url, "https://api.mistral.ai/v1/chat/completions")
        self.assertEqual(request.get_header("Authorization"), "Bearer fake")
        payload = json.loads(request.data)
        self.data = json.loads(payload["messages"][1]["content"])
        content = json.dumps({"changes": self.changes, "skipped": []})
        return BytesIO(json.dumps({
            "model": payload["model"], "usage": {"prompt_tokens": 20, "completion_tokens": 10},
            "choices": [{"finish_reason": self.finish, "message": {"content": content}}],
        }).encode())

    def invoke(self, script):
        env = dict(os.environ, PATH=f"{self.root}:{os.environ['PATH']}")
        return subprocess.run(["bash", script], cwd=self.root, env=env, capture_output=True, text=True)

    def test_population(self):
        self.finish = "length"
        with self.assertRaises(ValueError):
            populate.main()
        self.assertFalse(populate.PROCESSED.exists())
        self.finish = "stop"
        populate.main()
        self.assertEqual(self.data["mail"], ["Subject: Seminar\nTalk at 10:00"])
        self.assertEqual(self.data["sources"], {"Talks": "Seminar"})
        self.assertEqual(populate.PROCESSED.read_text(), "example\n")
        self.changes[0]["fields"] = {"speaker": "Someone"}
        populate.main()
        self.assertEqual(self.data["mail"], [])
        event = json.loads(Path("events/2099-01-01-test.json").read_text())
        self.assertEqual(event["title"], "Test")
        self.assertEqual(event["speaker"], "Someone")

    def test_invalid_batch(self):
        self.changes.append({"id": "2099-02-30-invalid", "fields": {"date": "2099-02-30", "title": "Bad"}})
        with self.assertRaises(subprocess.CalledProcessError):
            populate.main()
        self.assertFalse(populate.PROCESSED.exists())
        self.assertFalse(Path("events/2099-01-01-test.json").exists())
        self.event.write_text('{"title":"No date"}')
        self.assertNotEqual(self.invoke("deploy.sh").returncode, 0)
        self.assertFalse((self.root / "rsync.args").exists())

    def test_path_traversal(self):
        self.changes[0]["id"] = "../outside"
        with self.assertRaises(ValueError):
            populate.main()
        self.assertFalse(Path("outside.json").exists())

    def test_deploy(self):
        result = self.invoke("deploy.sh")
        self.assertEqual(result.returncode, 0, result.stderr)
        args = (self.root / "rsync.args").read_text().splitlines()
        for directory in ("lib", "js", "events"):
            self.assertIn(directory, args)
        self.assertIn("--chmod=Da+rx,Fa+r", args)
        self.assertNotIn(".env", args)
        self.assertNotIn("inbox", args)
        sources = json.loads((self.root / "site-info.json").read_text())["sources"]
        self.assertEqual(sources, [{"name": "Talks", "url": "https://example.org/talks"}])


if __name__ == "__main__":
    unittest.main()
