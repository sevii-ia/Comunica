import asyncio
import os
import tempfile

from fastapi import FastAPI, File, HTTPException, Request, UploadFile
from faster_whisper import WhisperModel


MODEL_NAME = os.getenv("WHISPER_MODEL", "base")
DEVICE = os.getenv("WHISPER_DEVICE", "cpu")
COMPUTE_TYPE = os.getenv("WHISPER_COMPUTE_TYPE", "int8")
MAX_AUDIO_BYTES = 15 * 1024 * 1024
MIN_AUDIO_BYTES = 128


def bounded_int(name: str, default: int, minimum: int, maximum: int) -> int:
    value = os.getenv(name)
    try:
        parsed = int(value) if value is not None else default
    except ValueError:
        return default
    return min(maximum, max(minimum, parsed))


MAX_REQUEST_BYTES = bounded_int(
    "COMUNICA_SPEECH_MAX_REQUEST_BYTES", 16 * 1024 * 1024, 1024 * 1024, 20 * 1024 * 1024
)
ALLOWED_CONTENT_TYPES = {
    "audio/webm": ".webm",
    "audio/ogg": ".ogg",
    "audio/wav": ".wav",
    "audio/mpeg": ".mp3",
    "audio/mp4": ".m4a",
    "audio/aac": ".aac",
    "audio/flac": ".flac",
}
MAX_CONCURRENT_TRANSCRIPTIONS = bounded_int(
    "SPEECH_MAX_CONCURRENT_TRANSCRIPTIONS", 1, 1, 8
)
transcription_semaphore = asyncio.Semaphore(MAX_CONCURRENT_TRANSCRIPTIONS)

app = FastAPI(title="Comunica local speech service")
model = WhisperModel(MODEL_NAME, device=DEVICE, compute_type=COMPUTE_TYPE)


@app.get("/health")
def health() -> dict[str, str]:
    return {"status": "ok"}


@app.post("/transcribe")
async def transcribe(request: Request, audio: UploadFile = File(...)) -> dict[str, str]:
    content_length = request.headers.get("content-length")
    if content_length and content_length.isdigit() and int(content_length) > MAX_REQUEST_BYTES:
        raise HTTPException(status_code=413, detail="La solicitud de audio es demasiado grande.")

    content_type = (audio.content_type or "").split(";", 1)[0].strip().lower()
    if content_type not in ALLOWED_CONTENT_TYPES:
        raise HTTPException(status_code=415, detail="El formato de audio no es compatible.")

    if transcription_semaphore.locked():
        raise HTTPException(status_code=429, detail="El servicio de audio esta ocupado.")

    await transcription_semaphore.acquire()
    temporary_path = None
    try:
        try:
            contents = await audio.read(MAX_AUDIO_BYTES + 1)
        finally:
            await audio.close()

        if len(contents) < MIN_AUDIO_BYTES:
            raise HTTPException(status_code=400, detail="El audio esta vacio o es demasiado corto.")
        if len(contents) > MAX_AUDIO_BYTES:
            raise HTTPException(status_code=413, detail="El audio es demasiado grande.")

        suffix = ALLOWED_CONTENT_TYPES[content_type]
        with tempfile.NamedTemporaryFile(delete=False, suffix=suffix) as temporary_file:
            temporary_file.write(contents)
            temporary_path = temporary_file.name

        segments, info = model.transcribe(
            temporary_path,
            language="es",
            vad_filter=True,
            beam_size=1,
        )
        text = " ".join(segment.text.strip() for segment in segments).strip()
        return {"text": text, "language": info.language or "es"}
    except HTTPException:
        raise
    except Exception as error:
        raise HTTPException(status_code=500, detail="No se pudo transcribir el audio.") from error
    finally:
        if temporary_path:
            try:
                os.unlink(temporary_path)
            except OSError:
                pass
        transcription_semaphore.release()
