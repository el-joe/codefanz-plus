#!/usr/bin/env python3
"""Render one image through the local ComfyUI API (Z-Image Turbo) and save it as PNG.

Usage: generate.py --prompt "..." --out path.png [--width 1536] [--height 864] [--seed 42] [--steps 9]
"""
import argparse
import json
import time
import urllib.request
import uuid

API = "http://127.0.0.1:8188"

NEGATIVE = "text, letters, words, watermark, logo, signature, blurry, low quality, deformed, oversaturated, cartoon"


def workflow(prompt: str, width: int, height: int, seed: int, steps: int) -> dict:
    return {
        "1": {"class_type": "UNETLoader", "inputs": {"unet_name": "z_image_turbo_nvfp4.safetensors", "weight_dtype": "default"}},
        "2": {"class_type": "ModelSamplingAuraFlow", "inputs": {"model": ["1", 0], "shift": 3.0}},
        "3": {"class_type": "CLIPLoader", "inputs": {"clip_name": "qwen_3_4b_fp8_mixed.safetensors", "type": "lumina2"}},
        "4": {"class_type": "VAELoader", "inputs": {"vae_name": "ae.safetensors"}},
        "5": {"class_type": "CLIPTextEncode", "inputs": {"clip": ["3", 0], "text": prompt}},
        "6": {"class_type": "CLIPTextEncode", "inputs": {"clip": ["3", 0], "text": NEGATIVE}},
        "7": {"class_type": "EmptySD3LatentImage", "inputs": {"width": width, "height": height, "batch_size": 1}},
        "8": {"class_type": "KSampler", "inputs": {
            "model": ["2", 0], "positive": ["5", 0], "negative": ["6", 0], "latent_image": ["7", 0],
            "seed": seed, "steps": steps, "cfg": 1.0, "sampler_name": "res_multistep", "scheduler": "simple", "denoise": 1.0,
        }},
        "9": {"class_type": "VAEDecode", "inputs": {"samples": ["8", 0], "vae": ["4", 0]}},
        "10": {"class_type": "SaveImage", "inputs": {"images": ["9", 0], "filename_prefix": "codefanz"}},
    }


def call(path: str, payload: dict | None = None) -> dict:
    data = json.dumps(payload).encode() if payload is not None else None
    request = urllib.request.Request(API + path, data=data, headers={"Content-Type": "application/json"})
    with urllib.request.urlopen(request, timeout=60) as response:
        return json.loads(response.read())


def main() -> None:
    parser = argparse.ArgumentParser()
    parser.add_argument("--prompt", required=True)
    parser.add_argument("--out", required=True)
    parser.add_argument("--width", type=int, default=1536)
    parser.add_argument("--height", type=int, default=864)
    parser.add_argument("--seed", type=int, default=42)
    parser.add_argument("--steps", type=int, default=9)
    args = parser.parse_args()

    prompt_id = call("/prompt", {"prompt": workflow(args.prompt, args.width, args.height, args.seed, args.steps), "client_id": str(uuid.uuid4())})["prompt_id"]

    for _ in range(600):
        history = call(f"/history/{prompt_id}")
        if prompt_id in history:
            entry = history[prompt_id]
            if entry.get("status", {}).get("status_str") == "error":
                raise SystemExit(json.dumps(entry["status"], indent=1)[:2000])
            image = entry["outputs"]["10"]["images"][0]
            query = urllib.parse.urlencode({"filename": image["filename"], "subfolder": image["subfolder"], "type": image["type"]})
            with urllib.request.urlopen(f"{API}/view?{query}", timeout=60) as response, open(args.out, "wb") as handle:
                handle.write(response.read())
            print(args.out)
            return
        time.sleep(1)
    raise SystemExit("Timed out waiting for ComfyUI")


if __name__ == "__main__":
    import urllib.parse  # noqa: E402

    main()
