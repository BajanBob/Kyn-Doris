"""KYN house voice: Kokoro v1.0, voice af_heart (US female), speed 0.95.
Usage: python3 narrate.py script.json [outdir]
script.json = [["clip_name", "Text to read"], ...]  -> outdir/clip_name.wav (24 kHz mono)
Model files (Apache 2.0, commercial use OK, no credit needed):
  https://github.com/thewh1teagle/kokoro-onnx/releases/download/model-files-v1.0/kokoro-v1.0.onnx
  https://github.com/thewh1teagle/kokoro-onnx/releases/download/model-files-v1.0/voices-v1.0.bin
pip install kokoro-onnx soundfile
"""
import json, os, sys, soundfile as sf
from kokoro_onnx import Kokoro
VOICE, SPEED, LANG = "af_heart", 0.95, "en-us"
here = os.path.dirname(os.path.abspath(__file__))
model = os.environ.get("KOKORO_DIR", here)
k = Kokoro(os.path.join(model, "kokoro-v1.0.onnx"), os.path.join(model, "voices-v1.0.bin"))
src = sys.argv[1]; out = sys.argv[2] if len(sys.argv) > 2 else "."
os.makedirs(out, exist_ok=True)
for name, text in json.load(open(src)):
    a, sr = k.create(text, voice=VOICE, speed=SPEED, lang=LANG)
    sf.write(os.path.join(out, f"{name}.wav"), a, sr)
    print(f"{name}: {len(a)/sr:.1f}s")
