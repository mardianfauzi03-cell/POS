#!/usr/bin/env python3
"""
POS Android Print Bridge Companion (Scenario A: Direct Wi-Fi / USB-OTG / Bluetooth Serial Thermal Printer)
Run on Android via Termux (`python android_print_bridge.py`) to accept local silent print jobs
from Chrome/Firefox Android (`http://127.0.0.1:9191/print`) without opening a browser print dialog.
"""
import base64
import json
import os
import socket
from http.server import BaseHTTPRequestHandler, HTTPServer

LISTEN_HOST = os.environ.get("POS_BRIDGE_HOST", "127.0.0.1")
LISTEN_PORT = int(os.environ.get("POS_BRIDGE_PORT", "9191"))
PRINTER_TARGET = os.environ.get("POS_PRINTER_TARGET", "tcp://192.168.1.200:9100")


def send_escpos_bytes(raw_bytes: bytes):
    if PRINTER_TARGET.startswith("tcp://"):
        host_port = PRINTER_TARGET[6:]
        host, port_str = host_port.split(":", 1)
        with socket.create_connection((host, int(port_str)), timeout=5) as sock:
            sock.sendall(raw_bytes)
        return f"Sent {len(raw_bytes)} bytes to {PRINTER_TARGET}"

    # Local device node (e.g. /dev/usb/lp0 or Termux mapped serial device)
    with open(PRINTER_TARGET, "wb") as dev:
        dev.write(raw_bytes)
    return f"Wrote {len(raw_bytes)} bytes to {PRINTER_TARGET}"


class BridgeHandler(BaseHTTPRequestHandler):
    def _set_cors(self, code=200):
        self.send_response(code)
        self.send_header("Content-Type", "application/json")
        self.send_header("Access-Control-Allow-Origin", "*")
        self.send_header("Access-Control-Allow-Methods", "GET, POST, OPTIONS")
        self.send_header("Access-Control-Allow-Headers", "Content-Type")
        self.end_headers()

    def do_OPTIONS(self):
        self._set_cors(204)

    def do_GET(self):
        if self.path == "/health":
            self._set_cors(200)
            self.wfile.write(json.dumps({"ok": True, "target": PRINTER_TARGET}).encode())
            return
        self._set_cors(404)
        self.wfile.write(b'{"ok":false,"error":"Not found"}')

    def do_POST(self):
        if self.path != "/print":
            self._set_cors(404)
            self.wfile.write(b'{"ok":false,"error":"Not found"}')
            return
        length = int(self.headers.get("Content-Length", "0"))
        body = json.loads(self.rfile.read(length).decode("utf-8") or "{}")
        b64 = body.get("escpos_base64", "")
        if not b64:
            self._set_cors(400)
            self.wfile.write(b'{"ok":false,"error":"Missing escpos_base64"}')
            return
        try:
            raw = base64.b64decode(b64)
            msg = send_escpos_bytes(raw)
            self._set_cors(200)
            self.wfile.write(json.dumps({"ok": True, "message": msg}).encode())
        except Exception as exc:
            self._set_cors(500)
            self.wfile.write(json.dumps({"ok": False, "error": str(exc)}).encode())


if __name__ == "__main__":
    print(f"POS Android Print Bridge listening on http://{LISTEN_HOST}:{LISTEN_PORT} -> {PRINTER_TARGET}")
    HTTPServer((LISTEN_HOST, LISTEN_PORT), BridgeHandler).serve_forever()
