"""Automated tests for Cielo Sales Reconciler (SQLite WAL, TID merge, 06:00 AM archiving & editable history)."""

from __future__ import annotations

import datetime
import json
import sqlite3
import tempfile
import threading
import unittest
import urllib.error
import urllib.request
from pathlib import Path

from backend.storage import (
    SqliteDayStore,
    business_day_for,
    parse_cielo_date_iso,
    parse_valor_br,
)
from server import BASE_DIR, CieloHTTPServer


class FakeClock:
    def __init__(self, dt: datetime.datetime) -> None:
        self.current = dt

    def __call__(self) -> datetime.datetime:
        return self.current


class TestHelpers(unittest.TestCase):
    def test_br_currency_with_thousands(self) -> None:
        self.assertAlmostEqual(parse_valor_br("1.234,56"), 1234.56)
        self.assertAlmostEqual(parse_valor_br("R$ 12.345,67"), 12345.67)
        self.assertAlmostEqual(parse_valor_br("1.234.567,89"), 1234567.89)
        self.assertAlmostEqual(parse_valor_br("420,00"), 420.0)
        self.assertAlmostEqual(parse_valor_br("R$ 15,188.37"), 15188.37)
        self.assertAlmostEqual(parse_valor_br("1.234"), 1234.0)
        self.assertAlmostEqual(parse_valor_br(1850.5), 1850.5)
        self.assertAlmostEqual(parse_valor_br(""), 0.0)

    def test_cielo_date_parsing(self) -> None:
        self.assertEqual(parse_cielo_date_iso("14/12/2026"), "2026-12-14")
        self.assertEqual(parse_cielo_date_iso("2026-12-15"), "2026-12-15")
        self.assertEqual(parse_cielo_date_iso(46371), "2026-12-15")
        self.assertIsNone(parse_cielo_date_iso(""))
        self.assertIsNone(parse_cielo_date_iso("invalid"))

    def test_business_day_rollover_at_6am(self) -> None:
        self.assertEqual(business_day_for(datetime.datetime(2026, 12, 14, 14, 0), 6), "2026-12-14")
        self.assertEqual(business_day_for(datetime.datetime(2026, 12, 15, 0, 30), 6), "2026-12-14")
        self.assertEqual(business_day_for(datetime.datetime(2026, 12, 15, 5, 59), 6), "2026-12-14")
        self.assertEqual(business_day_for(datetime.datetime(2026, 12, 15, 6, 0), 6), "2026-12-15")


class TestWalHistoryAndApi(unittest.TestCase):
    def setUp(self) -> None:
        self.tmpdir = tempfile.TemporaryDirectory()
        self.clock = FakeClock(datetime.datetime(2026, 12, 15, 14, 0, 0))
        self.store = SqliteDayStore(Path(self.tmpdir.name), reset_hour=6, clock=self.clock)
        self.server = CieloHTTPServer(("127.0.0.1", 0), store=self.store, static_root=BASE_DIR)
        self.port = self.server.server_address[1]
        self.base_url = f"http://127.0.0.1:{self.port}"
        self.thread = threading.Thread(target=self.server.serve_forever, daemon=True)
        self.thread.start()

    def tearDown(self) -> None:
        self.server.shutdown()
        self.server.server_close()
        self.thread.join(timeout=2)
        self.store.close()
        self.tmpdir.cleanup()

    def _req(self, method: str, path: str, body: dict | None = None) -> tuple[int, dict]:
        data = None
        headers = {}
        if body is not None:
            data = json.dumps(body).encode("utf-8")
            headers["Content-Type"] = "application/json"
        req = urllib.request.Request(
            f"{self.base_url}{path}", data=data, headers=headers, method=method
        )
        try:
            with urllib.request.urlopen(req, timeout=5) as resp:
                return resp.status, json.loads(resp.read().decode("utf-8"))
        except urllib.error.HTTPError as err:
            try:
                return err.code, json.loads(err.read().decode("utf-8"))
            finally:
                err.close()

    def test_sqlite_wal_mode(self) -> None:
        status, health = self._req("GET", "/api/health")
        self.assertEqual(status, 200)
        self.assertEqual(health["storage"], "sqlite-wal")
        self.assertEqual(health["reset_hour"], 6)

        with sqlite3.connect(str(self.store.db_path)) as conn:
            mode = conn.execute("PRAGMA journal_mode;").fetchone()[0]
            self.assertEqual(mode.lower(), "wal")

    def test_handoff_merge_6am_cielo_date_archiving_and_editable_history(self) -> None:
        headers = [
            "Data da venda",
            "Hora da venda",
            "Forma de pagamento",
            "Quantidade total de parcelas",
            "Bandeira",
            "Valor bruto",
            "TID",
        ]

        # 15/12 14:00 - Faturamento imports spreadsheet containing sales from 14/12 and 15/12
        # -> 15/12 (newest date) goes to active screen; 14/12 (older date) goes straight to History!
        st1, imp1 = self._req(
            "POST",
            "/api/today/import",
            {
                "filename": "cielo_14h.xlsx",
                "shift": "Faturamento",
                "headers": headers,
                "ignored_count": 3,
                "rows": [
                    {
                        "tid": "TID-001",
                        "cells": ["15/12/2026", "09:10", "Crédito parcelado loja", 10, "Visa", 1850.0, "TID-001"],
                        "valor_bruto": 1850.0,
                    },
                    {
                        "tid": "TID-002",
                        "cells": ["15/12/2026", "10:20", "Crédito à vista", "", "Mastercard", 2490.5, "TID-002"],
                        "valor_bruto": 2490.5,
                    },
                    {
                        "tid": "TID-OLD",
                        "cells": ["14/12/2026", "23:40", "Crédito parcelado loja", 6, "Elo", 420.0, "TID-OLD"],
                        "valor_bruto": 420.0,
                    },
                ],
            },
        )
        self.assertEqual(st1, 200)
        self.assertEqual(imp1["summary"]["added"], 2)  # Only 15/12 rows in active screen
        self.assertEqual(imp1["day"]["cielo_date"], "2026-12-15")
        self.assertEqual(len(imp1["summary"]["routed_to_history"]), 1)
        self.assertEqual(imp1["summary"]["routed_to_history"][0]["date"], "2026-12-14")

        # Mark TID-OLD as launched directly in History (2026-12-14)
        self._req(
            "POST",
            "/api/history/2026-12-14/toggle",
            {"tid": "TID-OLD", "status": "lancado", "shift": "Faturamento"},
        )

        # Faturamento launches TID-001 on active screen; TID-002 stays pending
        st_t1, t1 = self._req(
            "POST",
            "/api/today/toggle",
            {"tid": "TID-001", "status": "lancado", "shift": "Faturamento"},
        )
        self.assertEqual(st_t1, 200)
        orig_ts = t1["item"]["lancado_em"]

        # 15/12 18:15 - Recepção uploads updated spreadsheet (merges without losing TID-001)
        self.clock.current = datetime.datetime(2026, 12, 15, 18, 15, 0)
        st2, imp2 = self._req(
            "POST",
            "/api/today/import",
            {
                "filename": "cielo_18h.xlsx",
                "shift": "Recepção",
                "headers": headers,
                "ignored_count": 5,
                "rows": [
                    {
                        "tid": "TID-001",
                        "cells": ["15/12/2026", "09:10", "Crédito parcelado loja", 10, "Visa", 9999.99, "TID-001"],
                        "valor_bruto": 9999.99,
                    },
                    {
                        "tid": "TID-003",
                        "cells": ["15/12/2026", "18:05", "Crédito parcelado loja", 3, "Visa", 1100.0, "TID-003"],
                        "valor_bruto": 1100.0,
                    },
                ],
            },
        )
        self.assertEqual(st2, 200)
        self.assertEqual(imp2["summary"]["added"], 1)
        self.assertEqual(imp2["summary"]["preserved_done"], 1)

        # 16/12 00:45 (still before 06:00) -> stays on active screen, not archived yet
        self.clock.current = datetime.datetime(2026, 12, 16, 0, 45, 0)
        _, poll = self._req(
            "GET", f"/api/today?since_version={imp2['day']['version']}&since_day=2026-12-15"
        )
        self.assertFalse(poll["changed"])

        # 16/12 06:00 -> active screen clears AND final state is archived by Cielo Data da venda!
        self.clock.current = datetime.datetime(2026, 12, 16, 6, 0, 0)
        st_new, new_day = self._req(
            "GET", f"/api/today?since_version={imp2['day']['version']}&since_day=2026-12-15"
        )
        self.assertEqual(st_new, 200)
        self.assertTrue(new_day["changed"])
        self.assertEqual(new_day["date"], "2026-12-16")
        self.assertEqual(new_day["day"]["rows"], [])

        # Check History list: BOTH Cielo dates (2026-12-15 and 2026-12-14) were archived accurately!
        st_h, hist = self._req("GET", "/api/history")
        self.assertEqual(st_h, 200)
        days_by_date = {d["date"]: d for d in hist["days"]}
        self.assertIn("2026-12-15", days_by_date)
        self.assertIn("2026-12-14", days_by_date)

        # 2026-12-14 has 1 launched, 0 pending
        self.assertEqual(days_by_date["2026-12-14"]["done_count"], 1)
        self.assertEqual(days_by_date["2026-12-14"]["pending_count"], 0)

        # 2026-12-15 has 1 launched (TID-001) and 2 pending (TID-002, TID-003) clearly identified!
        self.assertEqual(days_by_date["2026-12-15"]["done_count"], 1)
        self.assertEqual(days_by_date["2026-12-15"]["pending_count"], 2)

        # Open 2026-12-15 in History and verify original timestamp preserved
        st_hd, hd = self._req("GET", "/api/history/2026-12-15")
        self.assertEqual(st_hd, 200)
        h_by_tid = {r["tid"]: r for r in hd["day"]["rows"]}
        self.assertEqual(h_by_tid["TID-001"]["status"], "lancado")
        self.assertEqual(h_by_tid["TID-001"]["lancado_em"], orig_ts)
        self.assertEqual(h_by_tid["TID-002"]["status"], "pendente")

        # Editability: regularize TID-002 in History as Recepção
        st_ht, ht = self._req(
            "POST",
            "/api/history/2026-12-15/toggle",
            {"tid": "TID-002", "status": "lancado", "shift": "Recepção"},
        )
        self.assertEqual(st_ht, 200)
        self.assertEqual(ht["item"]["status"], "lancado")
        self.assertEqual(ht["item"]["turno"], "Recepção")

        # Late merge inside History for 2026-12-15: preserves TID-001 & TID-002, adds TID-LATE
        st_hi, hi = self._req(
            "POST",
            "/api/history/2026-12-15/import",
            {
                "filename": "cielo_15dez_revisado.xlsx",
                "shift": "Faturamento",
                "headers": headers,
                "rows": [
                    {
                        "tid": "TID-001",
                        "cells": ["15/12/2026", "09:10", "Crédito parcelado loja", 10, "Visa", 1850.0, "TID-001"],
                        "valor_bruto": 1850.0,
                    },
                    {
                        "tid": "TID-LATE",
                        "cells": ["15/12/2026", "23:55", "Crédito à vista", "", "Amex", 800.0, "TID-LATE"],
                        "valor_bruto": 800.0,
                    },
                ],
            },
        )
        self.assertEqual(st_hi, 200)
        self.assertEqual(hi["summary"]["added"], 1)
        self.assertEqual(hi["summary"]["preserved_done"], 1)

        # Global search across all archived dates
        st_s1, s1 = self._req("GET", "/api/history/search?q=Amex")
        self.assertEqual(st_s1, 200)
        self.assertEqual(s1["total_matched"], 1)
        self.assertEqual(s1["results"][0]["tid"], "TID-LATE")
        self.assertEqual(s1["results"][0]["sale_date"], "2026-12-15")

        st_s2, s2 = self._req("GET", "/api/history/search?status=pendente")
        self.assertEqual(st_s2, 200)
        self.assertEqual(s2["total_matched"], 2)  # TID-003 and TID-LATE

        # Cross-day duplicate protection + date routing:
        # Uploading a spreadsheet with 16/12 (new) + 15/12 (already in history) routes 15/12 to History
        # and keeps only 16/12 on the active screen!
        st_dup, dup = self._req(
            "POST",
            "/api/today/import",
            {
                "filename": "cielo_16dez.xlsx",
                "shift": "Faturamento",
                "headers": headers,
                "rows": [
                    {
                        "tid": "TID-001",
                        "cells": ["15/12/2026", "09:10", "Crédito parcelado loja", 10, "Visa", 1850.0, "TID-001"],
                        "valor_bruto": 1850.0,
                    },
                    {
                        "tid": "TID-NEW-16",
                        "cells": ["16/12/2026", "09:00", "Crédito à vista", "", "Visa", 500.0, "TID-NEW-16"],
                        "valor_bruto": 500.0,
                    },
                ],
            },
        )
        self.assertEqual(st_dup, 200)
        self.assertEqual(dup["summary"]["added"], 1)
        self.assertEqual(dup["day"]["cielo_date"], "2026-12-16")
        self.assertEqual(len(dup["day"]["rows"]), 1)
        self.assertEqual(dup["day"]["rows"][0]["tid"], "TID-NEW-16")
        self.assertEqual(dup["summary"]["routed_to_history"][0]["date"], "2026-12-15")
        self.assertEqual(dup["summary"]["routed_to_history"][0]["preserved_done"], 1)

        # Now upload an older date (15/12) alone while 16/12 is open -> MUST NOT mix into 16/12!
        st_old_only, old_only = self._req(
            "POST",
            "/api/today/import",
            {
                "filename": "demo_dia_15dez.xlsx",
                "shift": "Faturamento",
                "headers": headers,
                "rows": [
                    {
                        "tid": "TID-15-EXTRA",
                        "cells": ["15/12/2026", "22:00", "Crédito à vista", "", "Visa", 300.0, "TID-15-EXTRA"],
                        "valor_bruto": 300.0,
                    }
                ],
            },
        )
        self.assertEqual(st_old_only, 200)
        # Active screen still has ONLY 16/12 (1 row)!
        self.assertEqual(old_only["day"]["cielo_date"], "2026-12-16")
        self.assertEqual(len(old_only["day"]["rows"]), 1)
        self.assertEqual(old_only["summary"]["routed_to_history"][0]["date"], "2026-12-15")
        self.assertEqual(old_only["summary"]["routed_to_history"][0]["added"], 1)

        # Now upload a NEWER date (17/12) while 16/12 is open -> auto-archives 16/12 to History!
        st_newer, newer = self._req(
            "POST",
            "/api/today/import",
            {
                "filename": "demo_dia_17dez.xlsx",
                "shift": "Faturamento",
                "headers": headers,
                "rows": [
                    {
                        "tid": "TID-17-1",
                        "cells": ["17/12/2026", "09:30", "Crédito à vista", "", "Visa", 750.0, "TID-17-1"],
                        "valor_bruto": 750.0,
                    }
                ],
            },
        )
        self.assertEqual(st_newer, 200)
        self.assertEqual(newer["summary"]["archived_previous_date"], "2026-12-16")
        self.assertEqual(newer["day"]["cielo_date"], "2026-12-17")
        self.assertEqual(len(newer["day"]["rows"]), 1)
        _, h_after = self._req("GET", "/api/history")
        self.assertIn("2026-12-16", {d["date"] for d in h_after["days"]})

    def test_static_security_and_assets(self) -> None:
        for url in ("/", "/index.html", "/css/styles.css", "/js/app.js", "/vendor/xlsx.full.min.js"):
            with urllib.request.urlopen(f"{self.base_url}{url}", timeout=5) as resp:
                self.assertEqual(resp.status, 200)
                self.assertGreater(len(resp.read()), 0)

        for blocked in (
            "/server.py",
            "/backend/storage.py",
            "/data/cielo.db",
            "/deploy/windows/start_cielo.bat",
            "/../etc/passwd",
        ):
            st, _ = self._req("GET", blocked)
            self.assertIn(st, (403, 404))


if __name__ == "__main__":
    unittest.main()
