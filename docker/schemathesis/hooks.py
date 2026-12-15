# Authenticates the fuzzer as the machine client crm-tools (ADR 0034). The token lives five minutes and
# is requested again every four. The secret comes from the environment, never from a command line.
import os

import requests
import schemathesis

TOKEN_URL = os.environ["OIDC_DISCOVERY_URL"] + "protocol/openid-connect/token"
CERTIFICATE_AUTHORITY = os.environ["OIDC_CA_FILE"]
REFRESH_SECONDS = 240


@schemathesis.auth(refresh_interval=REFRESH_SECONDS)
class ClientCredentials:
    def get(self, case, context):
        response = requests.post(
            TOKEN_URL,
            auth=("crm-tools", os.environ["KEYCLOAK_TOOLS_CLIENT_SECRET"]),
            data={"grant_type": "client_credentials", "scope": "crm-api"},
            verify=CERTIFICATE_AUTHORITY,
            timeout=10,
        )
        response.raise_for_status()
        return response.json()["access_token"]

    def set(self, case, data, context):
        case.headers = case.headers or {}
        case.headers["Authorization"] = f"Bearer {data}"
