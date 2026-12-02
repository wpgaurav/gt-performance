#!/usr/bin/env python3
"""Build a verified RFC 9842 raw-dictionary Zstandard frame for WP-CLI publication."""
import argparse
import base64
import hashlib
import json
import subprocess
from pathlib import Path

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument("previous", type=Path)
parser.add_argument("current", type=Path)
parser.add_argument("output", type=Path)
args = parser.parse_args()
previous = args.previous.read_bytes()
current = args.current.read_bytes()
if not (0 < len(previous) <= 262144 and 0 < len(current) <= 262144):
    parser.error("Each public source must be between 1 byte and 256 KiB.")
frame = subprocess.run(["zstd", "-q", "-6", "-c", "-D", str(args.previous)], input=current, capture_output=True, check=True).stdout
decoded = subprocess.run(["zstd", "-qd", "-c", "-D", str(args.previous)], input=frame, capture_output=True, check=True).stdout
if decoded != current:
    raise SystemExit("Dictionary round-trip failed.")
def sha(value):
    return hashlib.sha256(value).hexdigest()
args.output.write_text(json.dumps({"from": sha(previous), "to": sha(current), "frame_sha256": sha(frame), "frame": base64.b64encode(frame).decode("ascii")}) + "\n")
print(f"Verified {len(current)} source bytes, {len(frame) + 40} dcz bytes including the header.")
