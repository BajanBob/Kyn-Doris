# KYN house voice

All KYN audio (videos, voice notes, Nurse Doris clips) uses the same voice so it sounds like one person.

| Setting | Value |
|---|---|
| Engine | Kokoro v1.0 (kokoro-onnx), runs offline |
| Voice | `af_heart` (US female) |
| Speed | 0.95 |
| Licence | Apache 2.0: commercial use allowed, no credit line needed |

Run: `python3 narrate.py my-script.json out/` (see the header of narrate.py for the model download links).

## Writing scripts for the voice
- Write **KYN** as `K Y N` so it is spelled out, not read as "kin".
- Phone numbers digit by digit: `two three five, eight oh eight oh` (235-8080), `two three oh, six one two oh` (230-6120).
- Web addresses spoken: `k y n pharmacy dot com, slash join`; email `passports at k y n pharmacy dot com`.
- Spell out dates and figures: `the first of January, twenty twenty-seven`, `forty-eight hours`.
- Keep sentences short; a full stop gives a natural pause.
- Captions should show the written form (KYN, 235-8080), not the spoken spelling.

## Finishing audio
Loudness-normalise the final track: `ffmpeg -i in.wav -af loudnorm=I=-16:TP=-1.5:LRA=11 out.m4a`.

`intro-script.json` is the script of the 3-minute member introduction video on kynpharmacy.com.
