import importlib.util
import unittest
from urllib.parse import parse_qs, urlsplit

from cas_client import CasClient

from .stub_cas import CLIENT_ID, CLIENT_SECRET, USER, StubCas

if importlib.util.find_spec('django') is None:
    raise unittest.SkipTest('Django is not installed')

import django
from django.conf import settings
from django.http import HttpResponse, JsonResponse
from django.shortcuts import redirect
from django.test import Client, override_settings
from django.urls import path, re_path

from cas_client.middleware import django_role_required

settings.configure(
    SECRET_KEY='only-for-these-tests',
    ALLOWED_HOSTS=['*'],
    ROOT_URLCONF=__name__,
    SESSION_ENGINE='django.contrib.sessions.backends.cache',
    MIDDLEWARE=[
        'django.contrib.sessions.middleware.SessionMiddleware',
        'cas_client.middleware.DjangoCasMiddleware',
    ],
    CAS_PROTECTED_PATHS=['/dashboard', '/admin'],
)
django.setup()


def visit(request):
    """A public page that starts a session before anyone signs in."""
    request.session['basket'] = 'kept'
    return HttpResponse()


def callback(request):
    """The callback view the README tells integrators to write."""
    user = settings.CAS_CLIENT.validate_token(request.GET['token'])
    if not user:
        return HttpResponse(status=401)
    request.session.cycle_key()
    request.session['cas_user'] = user
    return redirect('/dashboard')


def dashboard(request, rest=''):
    return JsonResponse({'user': request.cas_user, 'basket': request.session.get('basket')})


@django_role_required('admin')
def admin(request):
    return HttpResponse('admin area')


urlpatterns = [
    path('visit', visit),
    path('cas/callback', callback),
    path('admin', admin),
    re_path(r'^dashboard(?P<rest>.*)$', dashboard),
]


class DjangoMiddlewareTest(unittest.TestCase):
    def setUp(self):
        self.cas = StubCas()
        self.addCleanup(self.cas.close)
        self.use()

    def use(self, **options):
        overrides = override_settings(CAS_CLIENT=CasClient(self.cas.url, CLIENT_ID, CLIENT_SECRET, **options))
        overrides.enable()
        self.addCleanup(overrides.disable)

    def bearer(self, token, browser=None, url='/dashboard'):
        return (browser or Client()).get(url, HTTP_AUTHORIZATION=f'Bearer {token}')

    def test_a_token_used_at_the_callback_cannot_be_replayed(self):
        token = self.cas.issue_token()
        victim, attacker = Client(), Client()
        self.assertEqual(victim.get('/cas/callback', {'token': token}).status_code, 302)
        self.assertEqual(victim.get('/dashboard').json()['user']['username'], 'asha')

        self.assertEqual(attacker.get('/cas/callback', {'token': token}).status_code, 401)
        self.assertEqual(self.bearer(token, attacker).status_code, 302)
        self.assertNotIn('cas_user', attacker.session)

    def test_a_bearer_token_signs_in_once_and_the_session_takes_over(self):
        token, browser = self.cas.issue_token(), Client()
        self.assertEqual(self.bearer(token, browser).status_code, 200)
        self.assertEqual(browser.get('/dashboard').status_code, 200)
        self.assertEqual(self.bearer(token).status_code, 302)

    def test_the_cache_option_accepts_the_same_bearer_token_again(self):
        self.use(token_cache_ttl=60)
        token = self.cas.issue_token()
        self.assertEqual([self.bearer(token).status_code for _ in range(3)], [200, 200, 200])
        self.assertEqual(len(self.cas.validations()), 1)

    def test_a_path_prefix_does_not_open_protected_pages(self):
        for protected in ('/visit', '/app/visit'):
            with self.subTest(protected=protected), override_settings(CAS_PROTECTED_PATHS=[protected]):
                response = Client().get('/visit', SCRIPT_NAME='/app')
                self.assertEqual(self.return_url(response), ['/app/visit'])

    def test_a_bearer_login_changes_the_session_id(self):
        browser = Client()
        browser.get('/visit')
        planted = browser.cookies['sessionid'].value
        response = self.bearer(self.cas.issue_token(), browser)
        self.assertEqual(response.json()['basket'], 'kept')
        self.assertEqual(dict(browser.session), {'basket': 'kept', 'cas_user': USER})
        self.assertNotEqual(browser.cookies['sessionid'].value, planted)

        attacker = Client()
        attacker.cookies['sessionid'] = planted
        self.assertEqual(attacker.get('/dashboard').status_code, 302)

    def return_url(self, response):
        self.assertEqual(response.status_code, 302)
        location = urlsplit(response['Location'])
        self.assertEqual((location.netloc, location.path), ('', '/auth/login'))
        return parse_qs(location.query)['return_url']

    def test_the_return_url_is_encoded(self):
        response = Client().get('/dashboard/a%26return_url=https:%2F%2Fevil.example%23x y')
        self.assertEqual(self.return_url(response), ['/dashboard/a&return_url=https://evil.example#x y'])

    def test_the_return_url_stays_on_this_site(self):
        with override_settings(CAS_PROTECTED_PATHS=['/']):
            for path_info in ('//evil.example/x', '/\\evil.example', '/\t/evil.example', '/\x7f'):
                with self.subTest(path_info=path_info):
                    response = Client().get('/', PATH_INFO=path_info)
                    self.assertEqual(self.return_url(response), ['/'])

    def test_json_requests_get_401(self):
        response = Client().get('/dashboard', CONTENT_TYPE='application/json')
        self.assertEqual((response.status_code, response.json()), (401, {'error': 'Authentication required'}))

    def test_roles(self):
        self.assertEqual(self.bearer(self.cas.issue_token(roles=['admin']), url='/admin').status_code, 200)
        self.assertEqual(self.bearer(self.cas.issue_token(), url='/admin').status_code, 403)


if __name__ == '__main__':
    unittest.main()
