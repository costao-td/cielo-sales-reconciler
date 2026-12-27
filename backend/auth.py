"""IP-based station assignment, individual PINs, HMAC session tokens, and shift locks.

Pure Python 3 standard library (`hmac`, `hashlib`, `secrets`, `json`, `ipaddress`).
Configuration lives in `data/shift_config.json` (gitignored so real IPs and PINs
never enter version control). If `data/shift_config.json` does not exist or has
`"enabled": false`, the server runs in open/demo mode without restricting shifts.
"""

from __future__ import annotations

import datetime
import hashlib
import hmac
import ipaddress
import json
import os
import secrets
import tempfile
import threading
import time
from pathlib import Path
from typing import Any

VALID_SHIFTS = ("Faturamento", "Recepção")
VALID_UNLOCK_ACTIONS = {"faturamento", "recepcao", "supervisor", "admin"}
MAX_FAILED_ATTEMPTS = 5
LOCKOUT_SECONDS = 30


def _normalize_ip(ip_raw: str) -> str:
    ip = str(ip_raw or "").strip()
    if ip.startswith("::ffff:"):
        ip = ip[7:]
    try:
        return str(ipaddress.ip_address(ip))
    except ValueError:
        return ip


def _is_localhost(ip: str) -> bool:
    return ip in ("127.0.0.1", "::1", "localhost")


def _default_config() -> dict[str, Any]:
    return {
        "enabled": False,
        "default_shift": "Recepção",
        "allow_localhost_faturamento": True,
        "pins": {
            "faturamento": "",
            "recepcao": "",
            "supervisor": "",
            "admin": "",
        },
        "stations": [],
        "session_ttl_hours": 8,
    }


class ShiftAuthManager:
    """Manages IP-to-shift stations, individual PIN unlocks, and HMAC session tokens."""

    def __init__(
        self,
        data_dir: Path | str,
        *,
        config_filename: str = "shift_config.json",
    ) -> None:
        self.data_dir = Path(data_dir)
        self.data_dir.mkdir(parents=True, exist_ok=True)
        self.config_path = self.data_dir / config_filename
        self._lock = threading.RLock()
        self._secret = secrets.token_bytes(32)
        # Active tokens: token_str -> {ip, role, active_shift, expires_at}
        self._sessions: dict[str, dict[str, Any]] = {}
        # Simple brute-force tracker: ip -> {count, locked_until}
        self._failures: dict[str, dict[str, float]] = {}
        self._config: dict[str, Any] = _default_config()
        self.reload()

    def reload(self) -> None:
        with self._lock:
            if not self.config_path.is_file():
                self._config = _default_config()
                return
            try:
                raw = json.loads(self.config_path.read_text(encoding="utf-8"))
                if not isinstance(raw, dict):
                    self._config = _default_config()
                    return
                self._config = self._normalize_config(raw)
            except (OSError, json.JSONDecodeError):
                self._config = _default_config()

    def _normalize_config(self, raw: dict[str, Any]) -> dict[str, Any]:
        cfg = _default_config()
        cfg["enabled"] = bool(raw.get("enabled", False))
        default_shift = str(raw.get("default_shift") or "Recepção").strip()
        cfg["default_shift"] = default_shift if default_shift else "Recepção"
        cfg["allow_localhost_faturamento"] = bool(raw.get("allow_localhost_faturamento", True))

        try:
            ttl = float(raw.get("session_ttl_hours", 8))
            cfg["session_ttl_hours"] = max(0.5, min(ttl, 72.0))
        except (TypeError, ValueError):
            cfg["session_ttl_hours"] = 8.0

        raw_pins = raw.get("pins") if isinstance(raw.get("pins"), dict) else {}
        cfg["pins"] = {
            "faturamento": str(raw_pins.get("faturamento", "") or "").strip(),
            "recepcao": str(raw_pins.get("recepcao", "") or "").strip(),
            "supervisor": str(raw_pins.get("supervisor", "") or "").strip(),
            "admin": str(raw_pins.get("admin", "") or "").strip(),
        }

        stations: list[dict[str, str]] = []
        seen_ips: set[str] = set()
        raw_stations = raw.get("stations")
        if isinstance(raw_stations, list):
            for entry in raw_stations:
                if not isinstance(entry, dict):
                    continue
                ip = _normalize_ip(entry.get("ip", ""))
                shift = str(entry.get("shift", "")).strip()
                label = str(entry.get("label", "")).strip()[:80]
                if not ip or not shift or ip in seen_ips:
                    continue
                seen_ips.add(ip)
                stations.append({"ip": ip, "shift": shift, "label": label})

        # Backwards compatibility if someone wrote legacy `faturamento_ips`
        legacy_ips = raw.get("faturamento_ips")
        if isinstance(legacy_ips, list):
            for item in legacy_ips:
                ip = _normalize_ip(item if isinstance(item, str) else item.get("ip", ""))
                label = "" if isinstance(item, str) else str(item.get("label", "")).strip()[:80]
                if ip and ip not in seen_ips:
                    seen_ips.add(ip)
                    stations.append({"ip": ip, "shift": "Faturamento", "label": label})

        cfg["stations"] = stations
        return cfg

    def _save_config_unlocked(self) -> None:
        self.data_dir.mkdir(parents=True, exist_ok=True)
        fd, tmp_name = tempfile.mkstemp(
            prefix=".shift_config_",
            suffix=".tmp",
            dir=str(self.data_dir),
        )
        try:
            with os.fdopen(fd, "w", encoding="utf-8") as tmp_file:
                json.dump(self._config, tmp_file, ensure_ascii=False, indent=2)
                tmp_file.flush()
                os.fsync(tmp_file.fileno())
            os.replace(tmp_name, self.config_path)
        except Exception:
            if os.path.exists(tmp_name):
                os.unlink(tmp_name)
            raise

    @property
    def enabled(self) -> bool:
        with self._lock:
            return bool(self._config.get("enabled", False))

    def _find_station_unlocked(self, client_ip: str) -> dict[str, str] | None:
        for st in self._config.get("stations", []):
            if st["ip"] == client_ip:
                return st
        return None

    def _default_shift_for_ip_unlocked(self, client_ip: str) -> str:
        station = self._find_station_unlocked(client_ip)
        if station is not None:
            return station["shift"]
        if self._config.get("allow_localhost_faturamento", True) and _is_localhost(client_ip):
            return "Faturamento"
        return str(self._config.get("default_shift") or "Recepção")

    def _sign_token(self, raw_id: str, client_ip: str) -> str:
        sig = hmac.new(
            self._secret,
            f"{raw_id}:{client_ip}".encode("utf-8"),
            hashlib.sha256,
        ).hexdigest()[:24]
        return f"{raw_id}.{sig}"

    def _resolve_session_unlocked(
        self,
        client_ip: str,
        token: str | None,
    ) -> dict[str, Any] | None:
        if not token or "." not in token:
            return None
        sess = self._sessions.get(token)
        if sess is None:
            return None
        if sess["expires_at"] <= time.time():
            self._sessions.pop(token, None)
            return None
        if sess["ip"] != client_ip:
            return None
        raw_id = token.split(".", 1)[0]
        expected = self._sign_token(raw_id, client_ip)
        if not hmac.compare_digest(token, expected):
            return None
        return sess

    def get_context(
        self,
        client_ip_raw: str,
        token: str | None = None,
    ) -> dict[str, Any]:
        client_ip = _normalize_ip(client_ip_raw)
        with self._lock:
            enabled = bool(self._config.get("enabled", False))
            station = self._find_station_unlocked(client_ip)
            default_shift = self._default_shift_for_ip_unlocked(client_ip)

            if not enabled:
                return {
                    "enabled": False,
                    "client_ip": client_ip,
                    "station": station,
                    "default_shift": default_shift,
                    "active_shift": default_shift,
                    "role": "open",
                    "can_switch_freely": True,
                    "can_override_locks": True,
                    "can_manage_stations": False,
                    "available_shifts": list(VALID_SHIFTS),
                    "expires_at": None,
                }

            sess = self._resolve_session_unlocked(client_ip, token)
            if sess is None:
                return {
                    "enabled": True,
                    "client_ip": client_ip,
                    "station": station,
                    "default_shift": default_shift,
                    "active_shift": default_shift,
                    "role": "standard",
                    "can_switch_freely": False,
                    "can_override_locks": False,
                    "can_manage_stations": False,
                    "available_shifts": list(VALID_SHIFTS),
                    "expires_at": None,
                }

            role = sess["role"]
            active_shift = sess.get("active_shift") or default_shift
            return {
                "enabled": True,
                "client_ip": client_ip,
                "station": station,
                "default_shift": default_shift,
                "active_shift": active_shift,
                "role": role,
                "can_switch_freely": role == "admin",
                "can_override_locks": role in ("supervisor", "admin"),
                "can_manage_stations": role in ("supervisor", "admin"),
                "available_shifts": list(VALID_SHIFTS),
                "expires_at": datetime.datetime.fromtimestamp(sess["expires_at"])
                .replace(microsecond=0)
                .isoformat(),
            }

    def unlock(
        self,
        client_ip_raw: str,
        *,
        pin: str,
        action: str | None = None,
        current_token: str | None = None,
    ) -> dict[str, Any]:
        client_ip = _normalize_ip(client_ip_raw)
        action_norm = str(action or "").strip().lower()
        pin_str = str(pin or "").strip()

        if action_norm and action_norm != "auto" and action_norm not in VALID_UNLOCK_ACTIONS:
            raise ValueError(
                "Ação inválida. Use 'faturamento', 'recepcao', 'supervisor', 'admin' ou omita para detecção automática."
            )

        with self._lock:
            if not self._config.get("enabled", False):
                ctx = self.get_context(client_ip)
                return {"token": None, "context": ctx}

            # Rate-limit check per IP
            now_ts = time.time()
            fail_rec = self._failures.get(client_ip)
            if fail_rec and fail_rec["locked_until"] > now_ts:
                wait_sec = int(fail_rec["locked_until"] - now_ts) + 1
                raise RuntimeError(
                    f"Muitas tentativas incorretas. Aguarde {wait_sec}s para tentar novamente."
                )

            pins = self._config.get("pins", {})
            effective_action: str | None = None

            if not action_norm or action_norm == "auto":
                # Auto-detect role/shift strictly from the unique PIN entered
                for candidate in ("admin", "supervisor", "faturamento", "recepcao"):
                    expected = str(pins.get(candidate, "") or "").strip()
                    if expected and pin_str and hmac.compare_digest(pin_str, expected):
                        effective_action = candidate
                        break
            else:
                expected = str(pins.get(action_norm, "") or "").strip()
                if not expected:
                    raise PermissionError(f"PIN para '{action_norm}' não está configurado no servidor.")
                if pin_str and hmac.compare_digest(pin_str, expected):
                    effective_action = action_norm

            if effective_action is None:
                cur_count = int(fail_rec["count"]) + 1 if fail_rec else 1
                locked_until = now_ts + LOCKOUT_SECONDS if cur_count >= MAX_FAILED_ATTEMPTS else 0.0
                if cur_count >= MAX_FAILED_ATTEMPTS:
                    self._failures[client_ip] = {"count": 0, "locked_until": locked_until}
                else:
                    self._failures[client_ip] = {"count": cur_count, "locked_until": 0.0}
                raise PermissionError("PIN incorreto.")

            # Success -> clear failures
            self._failures.pop(client_ip, None)

            prev_sess = self._resolve_session_unlocked(client_ip, current_token)
            default_shift = self._default_shift_for_ip_unlocked(client_ip)

            if effective_action == "admin":
                new_role = "admin"
                new_shift = prev_sess["active_shift"] if prev_sess else default_shift
            elif effective_action == "supervisor":
                new_role = "supervisor"
                new_shift = prev_sess["active_shift"] if prev_sess else default_shift
            elif effective_action == "faturamento":
                new_role = prev_sess["role"] if prev_sess and prev_sess["role"] in ("supervisor", "admin") else "shift_override"
                new_shift = "Faturamento"
            else:  # recepcao
                new_role = prev_sess["role"] if prev_sess and prev_sess["role"] in ("supervisor", "admin") else "shift_override"
                new_shift = "Recepção"

            if current_token:
                self._sessions.pop(current_token, None)

            ttl_seconds = float(self._config.get("session_ttl_hours", 8)) * 3600.0
            raw_id = secrets.token_urlsafe(18)
            token = self._sign_token(raw_id, client_ip)
            self._sessions[token] = {
                "ip": client_ip,
                "role": new_role,
                "active_shift": new_shift,
                "expires_at": now_ts + ttl_seconds,
            }

            ctx = self.get_context(client_ip, token)
            return {"token": token, "matched": effective_action, "context": ctx}

    def lock(self, client_ip_raw: str, token: str | None) -> dict[str, Any]:
        client_ip = _normalize_ip(client_ip_raw)
        with self._lock:
            if token:
                self._sessions.pop(token, None)
            return {"context": self.get_context(client_ip, None)}

    def authorize_action(
        self,
        client_ip_raw: str,
        *,
        requested_shift: str,
        token: str | None = None,
    ) -> dict[str, Any]:
        """Validate whether this client IP/token is allowed to act as `requested_shift`.

        Returns `{shift, allow_override, role}`. Raises PermissionError if unauthorized.
        """
        ctx = self.get_context(client_ip_raw, token)
        req_shift = str(requested_shift or "").strip()
        if req_shift not in VALID_SHIFTS:
            req_shift = ctx["active_shift"]

        if not ctx["enabled"]:
            return {
                "shift": req_shift,
                "allow_override": True,
                "role": "open",
            }

        if ctx["can_switch_freely"]:
            return {
                "shift": req_shift,
                "allow_override": True,
                "role": ctx["role"],
            }

        if req_shift != ctx["active_shift"]:
            raise PermissionError(
                f"Esta estação está travada no turno '{ctx['active_shift']}'. Use o PIN de '{req_shift}' para trocar de turno."
            )

        return {
            "shift": ctx["active_shift"],
            "allow_override": bool(ctx["can_override_locks"]),
            "role": ctx["role"],
        }

    # =========================================================
    # GERENCIAMENTO DE ESTAÇÕES (SUPERVISOR E ADMIN)
    # =========================================================

    def _require_station_manager(self, client_ip_raw: str, token: str | None) -> dict[str, Any]:
        ctx = self.get_context(client_ip_raw, token)
        if not ctx["enabled"]:
            raise PermissionError(
                "O controle de travas por IP/PIN não está ativado (crie data/shift_config.json com enabled=true)."
            )
        if not ctx["can_manage_stations"]:
            raise PermissionError(
                "Acesso negado. Somente Supervisor ou Admin podem gerenciar estações/IPs."
            )
        return ctx

    def list_stations(self, client_ip_raw: str, token: str | None) -> dict[str, Any]:
        with self._lock:
            ctx = self._require_station_manager(client_ip_raw, token)
            return {
                "client_ip": ctx["client_ip"],
                "default_shift": self._config.get("default_shift", "Recepção"),
                "available_shifts": list(VALID_SHIFTS),
                "stations": [dict(s) for s in self._config.get("stations", [])],
            }

    def upsert_station(
        self,
        client_ip_raw: str,
        token: str | None,
        *,
        ip: str | None,
        shift: str,
        label: str = "",
    ) -> dict[str, Any]:
        with self._lock:
            ctx = self._require_station_manager(client_ip_raw, token)
            target_ip = _normalize_ip(ip) if ip else ctx["client_ip"]
            if not target_ip:
                raise ValueError("IP inválido.")
            try:
                ipaddress.ip_address(target_ip)
            except ValueError as exc:
                raise ValueError("Endereço IP inválido.") from exc

            clean_shift = str(shift or "").strip()
            if not clean_shift or len(clean_shift) > 40:
                raise ValueError("Perfil/turno inválido.")
            clean_label = str(label or "").strip()[:80]

            stations = self._config.get("stations", [])
            updated = False
            for st in stations:
                if st["ip"] == target_ip:
                    st["shift"] = clean_shift
                    st["label"] = clean_label
                    updated = True
                    break
            if not updated:
                stations.append({"ip": target_ip, "shift": clean_shift, "label": clean_label})

            self._config["stations"] = stations
            self._save_config_unlocked()
            return {
                "station": {"ip": target_ip, "shift": clean_shift, "label": clean_label},
                "stations": [dict(s) for s in stations],
                "context": self.get_context(client_ip_raw, token),
            }

    def delete_station(
        self,
        client_ip_raw: str,
        token: str | None,
        *,
        ip: str,
    ) -> dict[str, Any]:
        with self._lock:
            self._require_station_manager(client_ip_raw, token)
            target_ip = _normalize_ip(ip)
            stations = self._config.get("stations", [])
            before = len(stations)
            stations = [s for s in stations if s["ip"] != target_ip]
            deleted = len(stations) < before
            self._config["stations"] = stations
            if deleted:
                self._save_config_unlocked()
            return {
                "deleted": deleted,
                "ip": target_ip,
                "stations": [dict(s) for s in stations],
                "context": self.get_context(client_ip_raw, token),
            }
