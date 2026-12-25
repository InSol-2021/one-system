import importlib.util
import secrets
import unittest
from urllib.parse import parse_qs, urlsplit

from cas_client import CasClient
from cas_client.middleware import flask_cas_required, flask_role_required

from .stub_cas import CLIENT_ID, CLIENT_SECRET, StubCas

if importlib.util.find_spec('flask') is None:
    raise unittest.SkipTest('Flask is not installed')

import flask
from flask.sessions import SessionInterface, SessionMixin


class ServerSideSessions(SessionInterface):
    """Keeps sessions on the server, under the id in the cookie, like Flask-Session."""

    class Session(dict, SessionMixin):
        pass

    def __init__(self):
        self.stored = {}

    def open_session(self, app, request):
        sid = request.cookies.get('session')
        session = self.Session(self.stored.get(sid, {}))
        session.sid = sid if sid in self.stored else secrets.token_hex()
        return session

    def save_session(self, app, session, response):
        self.stored[session.sid] = dict(session)
        response.set_cookie('session', session.sid)

    def regenerate(self, session):
        if session:  # Flask-Session does nothing for an empty session either
            self.stored.pop(session.sid, None)
            session.sid = secrets.token_hex()


class FlaskDecoratorTest(unittest.TestCase):
    def setUp(self):
        self.cas = StubCas()
        self.addCleanup(self.cas.close)
        self.app = self.build_app()

    def build_app(self, **options):
        client = CasClient(self.cas.url, CLIENT_ID, CLIENT_SECRET, **options)
        app = flask.Flask(__name__)
        app.secret_key = 'only-for-these-tests'

        @app.get('/visit')
        def visit():
            flask.session['planted'] = 'by someone else'
            return ''

        @app.get('/callback')
        def callback():
            user = client.validate_token(flask.request.args['token'])
            if not user:
                return '', 401
            flask.session.clear()
            flask.session['cas_user'] = user
            return flask.redirect('/dashboard')

        @app.get('/dashboard')
        @app.get('/dashboard/<path:rest>')
        @flask_cas_required(client)
        def dashboard(rest=''):
            return flask.jsonify(user=flask.g.cas_user, session=dict(flask.session))

        @app.get('/admin')
        @flask_cas_required(client)
        @flask_role_required(client, 'admin')
        def admin():
            return 'admin area'

        return app

    def bearer(self, token, browser=None, url='/dashboard'):
        return (browser or self.app.test_client()).get(url, headers={'Authorization': f'Bearer {token}'})

    def test_a_token_used_at_the_callback_cannot_be_replayed(self):
        token = self.cas.issue_token()
        victim, attacker = self.app.test_client(), self.app.test_client()
        self.assertEqual(victim.get('/callback', query_string={'token': token}).status_code, 302)
        self.assertEqual(victim.get('/dashboard').json['user']['username'], 'asha')

        self.assertEqual(attacker.get('/callback', query_string={'token': token}).status_code, 401)
        self.assertEqual(self.bearer(token, attacker).status_code, 302)
        self.assertIsNone(attacker.get_cookie('session'))

    def test_a_bearer_token_signs_in_once_and_the_session_takes_over(self):
        token, browser = self.cas.issue_token(), self.app.test_client()
        self.assertEqual(self.bearer(token, browser).status_code, 200)
        self.assertEqual(browser.get('/dashboard').status_code, 200)
        self.assertEqual(self.bearer(token).status_code, 302)

    def test_the_cache_option_accepts_the_same_bearer_token_again(self):
        self.app = self.build_app(token_cache_ttl=60)
        token = self.cas.issue_token()
        self.assertEqual([self.bearer(token).status_code for _ in range(3)], [200, 200, 200])
        self.assertEqual(len(self.cas.validations()), 1)

    def test_a_bearer_login_starts_from_an_empty_session(self):
        browser = self.app.test_client()
        browser.get('/visit')
        response = self.bearer(self.cas.issue_token(), browser)
        self.assertEqual(list(response.json['session']), ['cas_user'])

    def test_a_bearer_login_changes_the_id_of_a_server_side_session(self):
        self.app.session_interface = ServerSideSessions()
        browser = self.app.test_client()
        browser.get('/visit')
        planted = browser.get_cookie('session').value
        self.assertEqual(self.bearer(self.cas.issue_token(), browser).status_code, 200)
        self.assertEqual(browser.get('/dashboard').status_code, 200)

        attacker = self.app.test_client()
        attacker.set_cookie('session', planted)
        self.assertEqual(attacker.get('/dashboard').status_code, 302)

    def test_the_return_url_is_encoded(self):
        response = self.app.test_client().get('/dashboard/a%26return_url=https:%2F%2Fevil.example%23x y')
        self.assertEqual(response.status_code, 302)
        location = urlsplit(response.location)
        self.assertEqual((location.netloc, location.path), ('', '/auth/login'))
        self.assertEqual(parse_qs(location.query)['return_url'],
                         ['/dashboard/a&return_url=https://evil.example#x y'])

    def test_json_requests_get_401(self):
        response = self.app.test_client().get('/dashboard', content_type='application/json')
        self.assertEqual((response.status_code, response.json), (401, {'error': 'Authentication required'}))

    def test_roles(self):
        self.assertEqual(self.bearer(self.cas.issue_token(roles=['admin']), url='/admin').status_code, 200)
        self.assertEqual(self.bearer(self.cas.issue_token(), url='/admin').status_code, 403)


if __name__ == '__main__':
    unittest.main()
