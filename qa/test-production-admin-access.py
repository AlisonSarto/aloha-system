#!/usr/bin/env python3
"""Integration coverage for production administration roles.

Run against a disposable database after server/db/migrate.php up and
server/db/seed-test.php. Set ALOHA_TEST_URL to override the default URL.
"""
import json
import os
import time
import urllib.error
import urllib.parse
import urllib.request
import http.cookiejar


BASE_URL = os.environ.get("ALOHA_TEST_URL", "http://localhost:8001").rstrip("/")


class Client:
    def __init__(self, username, password):
        self.cookies = http.cookiejar.CookieJar()
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.cookies))
        status, _ = self.request("POST", "/api/login/", {"email": username, "senha": password})
        assert status == 200, f"login failed for {username}"
        status, context = self.request("GET", "/api/fabricas/context")
        assert status == 200, f"factory context failed for {username}"
        status, _ = self.request("POST", "/api/fabricas/context", {"fabrica_id": context["fabrica_id"]})
        assert status == 200, f"factory selection failed for {username}"

    def request(self, method, path, data=None):
        fields = []
        for key, value in (data or {}).items():
            if isinstance(value, list):
                fields.extend((key + "[]", item) for item in value)
            else:
                fields.append((key, value))
        payload = urllib.parse.urlencode(fields).encode() if data is not None else None
        req = urllib.request.Request(BASE_URL + path, data=payload, method=method)
        try:
            with self.opener.open(req) as response:
                return response.status, json.loads(response.read())
        except urllib.error.HTTPError as error:
            body = error.read()
            try:
                result = json.loads(body)
            except json.JSONDecodeError:
                result = {"message": body.decode(errors="replace")}
            return error.code, result


def expect(condition, message):
    if not condition:
        raise AssertionError(message)
    print(f"PASS {message}")


manager = Client("gerente.teste@aloha.com", "teste123")
status, data = manager.request("GET", "/api/producao/admin.php")
expect(status == 200 and data.get("perfil_gerente") is True, "manager can load the scoped production screen")
manager_id = manager.request("GET", "/api/login/profile")[1]["profile"]["id"]
expect(bool(data.get("turnos")) and all(int(s["gerente_id"]) == int(manager_id) for s in data["turnos"]), "manager sees only assigned shifts")
other_manager = Client("outro.gerente.teste@aloha.com", "teste123")
other_shift_id = other_manager.request("GET", "/api/producao/admin.php")[1]["turnos"][0]["id"]
status, _ = manager.request("POST", "/api/producao/admin.php", {"tipo": "equipe_turno", "turno_id": other_shift_id, "pessoas": []})
expect(status == 404, "manager cannot edit a shift outside the assigned scope")

suffix = str(int(time.time()))
person_name = "Access test person " + suffix
status, result = manager.request("POST", "/api/producao/admin.php", {"tipo": "pessoa", "nome": person_name})
expect(status == 200, "manager can add a production person")
person = next(p for p in manager.request("GET", "/api/producao/admin.php")[1]["pessoas"] if p["nome"] == person_name)
edited_name = person_name + " edited"
status, _ = manager.request("POST", "/api/producao/admin.php", {"tipo": "pessoa", "id": person["id"], "nome": edited_name})
expect(status == 200, "manager can edit a production person")

manager_data = manager.request("GET", "/api/producao/admin.php")[1]
shift = manager_data["turnos"][0]
team_ids = [int(p["id"]) for p in shift["pessoas"]] + [int(person["id"])]
status, result = manager.request("POST", "/api/producao/admin.php", {"tipo": "equipe_turno", "turno_id": shift["id"], "pessoas": team_ids})
expect(status == 200, f"manager can save the default team for an assigned shift (HTTP {status}: {result})")
manager_data = manager.request("GET", "/api/producao/admin.php")[1]
expect(any(p["id"] == person["id"] for p in manager_data["turnos"][0]["pessoas"]), "saved default team appears on the manager screen")
status, _ = manager.request("POST", "/api/producao/admin.php", {"tipo": "turno", "nome": "Unauthorized"})
expect(status == 403, "manager cannot edit general shift settings")

admin = Client("admin@aloha.com", "123")
status, admin_data = admin.request("GET", "/api/producao/admin.php")
expect(status == 200 and not admin_data.get("perfil_gerente") and bool(admin_data.get("turnos")), "administrator retains the full production screen")
admin_person = next(p for p in admin_data["pessoas"] if p["id"] == person["id"])
expect(admin_person["nome"] == edited_name, "manager changes appear in the administrator screen")
admin_edit = edited_name + " admin"
status, _ = admin.request("POST", "/api/producao/admin.php", {"tipo": "pessoa", "id": person["id"], "nome": admin_edit})
expect(status == 200 and any(p["nome"] == admin_edit for p in admin.request("GET", "/api/producao/admin.php")[1]["pessoas"]), "administrator can still edit production people")

operator = Client("operador.teste@aloha.com", "teste123")
status, _ = operator.request("GET", "/api/producao/admin.php")
expect(status in (401, 403), "user without manager or administrator permission is denied")
