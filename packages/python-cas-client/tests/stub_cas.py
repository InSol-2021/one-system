"""A stand-in CAS server for the tests: real HTTP on loopback, single-use tokens."""

import json
import secrets
import ssl
import threading
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

CLIENT_ID = 'test-client'
CLIENT_SECRET = 'test-client-secret'
USER = {'id': 7, 'username': 'asha', 'email': 'asha@example.test'}


class StubCas:
    """Issues tokens and accepts each of them exactly once, like the real server.

    `certificate` is a PEM file with certificate and key; with it, the server speaks HTTPS.
    """

    def __init__(self, certificate=None):
        self.requests = []
        self._unused = {}
        self._next_reply = None
        self._next_redirect = None
        self._server = ThreadingHTTPServer(('127.0.0.1', 0), self._handler())
        self._server.daemon_threads = True
        if certificate:
            context = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
            context.load_cert_chain(certificate)
            self._server.socket = context.wrap_socket(self._server.socket, server_side=True)
        self.url = f"{'https' if certificate else 'http'}://127.0.0.1:{self._server.server_port}"
        threading.Thread(target=self._server.serve_forever, args=(0.01,), daemon=True).start()

    def close(self):
        self._server.shutdown()
        self._server.server_close()

    def issue_token(self, **changes):
        """Create an unused token for USER, with `changes` applied to the user."""
        token = f'eyJ0ZXN0IjoxfQ.{secrets.token_urlsafe(24)}.{secrets.token_urlsafe(16)}'
        self._unused[token] = {**USER, **changes}
        return token

    def reply_once(self, body, status=200):
        """Answer the next validation with this body instead of the normal reply."""
        self._next_reply = (status, body if isinstance(body, str) else json.dumps(body))

    def redirect_once(self, status, location):
        """Answer the next request, whatever it is, with this redirect."""
        self._next_redirect = (status, location)

    def validations(self):
        return [r for r in self.requests if r['path'] in ('/api/sso/validate', '/api/validate-token')]

    def _answer(self, path, data):
        if path == '/api/logout':
            return 200, '{"success": true}'
        if path == '/api/sso/token':
            token = self.issue_token(username=data['username'])
            return 200, json.dumps({'redirect_url': f'https://app.test/callback?token={token}', 'token': token})
        if self._next_reply:
            reply, self._next_reply = self._next_reply, None
            return reply
        if (data.get('client_id'), data.get('client_secret')) != (CLIENT_ID, CLIENT_SECRET):
            return 401, '{"error": "Invalid client credentials"}'
        user = self._unused.pop(data.get('token'), None)
        if user is None:
            return 401, '{"error": "Token has already been used"}'
        return 200, json.dumps({'valid': True, 'user': user, 'expires_at': '2099-01-01 00:00:00'})

    def _handler(stub):
        class Handler(BaseHTTPRequestHandler):
            def do_POST(self):
                raw = self.rfile.read(int(self.headers.get('Content-Length') or 0))
                stub.requests.append({'path': self.path, 'headers': dict(self.headers), 'body': raw.decode()})
                redirect, stub._next_redirect = stub._next_redirect, None
                status, body = (redirect[0], '') if redirect else stub._answer(self.path, json.loads(raw or b'{}'))
                payload = body.encode()
                self.send_response(status)
                if redirect:
                    self.send_header('Location', redirect[1])
                self.send_header('Content-Type', 'application/json')
                self.send_header('Content-Length', str(len(payload)))
                # The real server is a Laravel app and starts a session on these calls.
                self.send_header('Set-Cookie', 'laravel_session=set-by-cas; path=/; httponly')
                self.end_headers()
                self.wfile.write(payload)

            do_GET = do_POST  # a client that follows a redirect may change to GET

            def log_message(self, *args):
                pass

        return Handler
