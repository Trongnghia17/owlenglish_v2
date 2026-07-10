from __future__ import annotations

import argparse
import json
import sys
from pathlib import Path


def emit(payload: dict) -> None:
    print(json.dumps(payload, ensure_ascii=False), flush=True)


def fail(message: str, code: int = 1) -> int:
    emit({"success": False, "message": message})
    return code


def parse_args() -> argparse.Namespace:
    parser = argparse.ArgumentParser(description="Transcribe an audio file with faster-whisper.")
    parser.add_argument("audio_path", help="Path to the audio file.")
    parser.add_argument("--model", default="small.en", help="faster-whisper model name or local model path.")
    parser.add_argument("--language", default="", help="Language code, for example en. Leave empty to auto-detect.")
    parser.add_argument("--device", default="cpu", help="Runtime device: cpu, cuda, or auto.")
    parser.add_argument("--compute-type", default="int8", help="Compute type, for example int8, float16, float32.")
    parser.add_argument("--beam-size", type=int, default=5, help="Beam size used during decoding.")
    return parser.parse_args()


def main() -> int:
    args = parse_args()
    audio_path = Path(args.audio_path)

    if not audio_path.is_file():
        return fail("Audio file was not found.")

    try:
        from faster_whisper import WhisperModel
    except ModuleNotFoundError as exc:
        if exc.name == "faster_whisper":
            return fail("Python package faster-whisper is not installed. Run: python -m pip install -r requirements-transcription.txt")
        return fail(str(exc))

    try:
        model = WhisperModel(args.model, device=args.device, compute_type=args.compute_type)
        options = {
            "beam_size": args.beam_size,
            "vad_filter": True,
        }

        if args.language:
            options["language"] = args.language

        segments, info = model.transcribe(str(audio_path), **options)
        text_parts = [segment.text.strip() for segment in segments if segment.text and segment.text.strip()]

        emit(
            {
                "success": True,
                "text": " ".join(text_parts).strip(),
                "language": getattr(info, "language", None),
                "duration": getattr(info, "duration", None),
            }
        )
        return 0
    except Exception as exc:
        return fail(str(exc))


if __name__ == "__main__":
    sys.exit(main())
