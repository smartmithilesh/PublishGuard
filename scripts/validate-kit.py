#!/usr/bin/env python3
"""Static starter-kit verification; does not execute Docker/PHP or validate runtime."""
import json
from pathlib import Path
import xml.etree.ElementTree as ET
import yaml

root = Path(__file__).resolve().parents[1]
required = ["README.md", "AGENTS.md", "CHANGELOG.md", ".env.example", ".gitignore",
            "compose.yaml", "composer.json", "phpcs.xml.dist", ".github/workflows/ci.yml",
            "plugins/publishguard/publishguard.php", "plugins/publishguard/readme.txt"]
required += ["docs/" + p + ".md" for p in [
    "PRODUCT_SPEC", "ARCHITECTURE", "ROADMAP", "TASKS", "SECURITY", "TEST_PLAN",
    "RELEASE_CHECKLIST", "DECISIONS", "BUSINESS", "SOURCES"]]
for name in required:
    assert (root / name).is_file() and (root / name).stat().st_size, name
sprints = sorted((root / "sprints").glob("[0-9][0-9]-*.md"))
assert len(sprints) == 12
assert [int(p.name[:2]) for p in sprints] == list(range(1, 13))
for p in sprints:
    assert "Acceptance gate" in p.read_text() and "Implementation" in p.read_text()
for p in (root / "composer.json", root / ".vscode/extensions.json"):
    json.loads(p.read_text())
ET.parse(root / "phpcs.xml.dist")
compose = yaml.safe_load((root / "compose.yaml").read_text())
assert set(compose["services"]) == {"db", "wordpress"}
assert compose["services"]["wordpress"]["ports"][0].startswith("127.0.0.1:")
assert "ports" not in compose["services"]["db"]
assert all(x.split(":")[0] == "wp_data" or (root / x.split(":")[0]).is_dir()
           for x in compose["services"]["wordpress"]["volumes"])
workflow = yaml.load((root / ".github/workflows/ci.yml").read_text(), Loader=yaml.BaseLoader)
assert "on" in workflow and {"php", "compose"} <= set(workflow["jobs"])
assert not (root / ".env").exists()
print(f"PASS: {len(required)} required files, 12 sequential sprint prompts, JSON/XML/YAML parse, Compose mount/port checks and workflow structure. Runtime untested.")
