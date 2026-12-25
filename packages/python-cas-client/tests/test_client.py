import hashlib
import hmac
import shutil
import subprocess
import sys
import tempfile
import unittest
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
from unittest import mock

from cas_client import CasClient
from cas_client.client import _TokenCache

from .stub_cas import CLIENT_ID, CLIENT_SECRET, USER, StubCas


class CasClientTestCase(unittest.TestCase):
    def setUp(self):
        self.cas = StubCas()
        self.addCleanup(self.cas.close)

    def client(self, **options):
        return CasClient(self.cas.url, CLIENT_ID, CLIENT_SECRET, **options)


class ValidateTokenTest(CasClientTestCase):
    def test_returns_the_user_of_a_fresh_token(self):
        self.assertEqual(self.client().validate_token(self.cas.issue_token()), USER)

    def test_a_used_token_is_refused(self):
        client, token = self.client(), self.cas.issue_token()
        client.validate_token(token)
        self.assertIsNone(client.validate_token(token))
        self.assertEqual(len(self.cas.validations()), 2)

    def test_only_the_boolean_true_counts_as_valid(self):
        for valid in ('true', 'false', 'yes', 1, [True], {'ok': True}, False, 0, '', None):
            with self.subTest(valid=valid):
                self.cas.reply_once({'valid': valid, 'user': USER})
                self.assertIsNone(self.client().validate_token('token'))

    def test_a_missing_valid_field_is_a_failure(self):
        self.cas.reply_once({'user': USER})
        self.assertIsNone(self.client().validate_token('token'))

    def test_the_user_must_be_an_object(self):
        for reply in ({'valid': True}, *({'valid': True, 'user': u} for u in (None, 'admin', 1, [], ['admin']))):
            with self.subTest(reply=reply):
                self.cas.reply_once(reply)
                self.assertIsNone(self.client().validate_token('token'))

    def test_the_user_needs_an_id_and_a_name(self):
        incomplete = [{k: v for k, v in USER.items() if k != missing} for missing in ('id', 'username')]
        for changes in ({'id': None}, {'id': ''}, {'username': None}, {'username': ''}, {'username': 7}):
            incomplete.append({**USER, **changes})
        for user in incomplete:
            with self.subTest(user=user):
                self.cas.reply_once({'valid': True, 'user': user})
                self.assertIsNone(self.client().validate_token('token'))

    def test_errors_and_malformed_replies_are_failures(self):
        good = {'valid': True, 'user': USER}
        for status, body in ((201, good), (202, good), (206, good), (401, good), (500, good),
                             (200, 'not json'), (200, '[true]'), (200, 'true'), (200, '')):
            with self.subTest(status=status, body=body):
                self.cas.reply_once(body, status)
                self.assertIsNone(self.client().validate_token('token'))

    def test_an_unreachable_server_is_a_failure(self):
        client = self.client()
        self.cas.close()
        with self.assertLogs('cas_client', 'ERROR'):
            self.assertIsNone(client.validate_token('token'))


class RedirectTest(CasClientTestCase):
    def test_redirects_are_not_followed(self):
        other = StubCas()
        self.addCleanup(other.close)
        calls = {
            'token validation': lambda c: c.validate_token('the-token'),
            'SSO token generation': lambda c: c.generate_sso_token('asha'),
        }
        for status in (301, 302, 303, 307, 308):
            for name, call in calls.items():
                with self.subTest(status=status, call=name):
                    self.cas.redirect_once(status, f'{other.url}/api/sso/validate?token=the-token')
                    with self.assertLogs('cas_client') as logs:
                        self.assertIsNone(call(self.client()))
                    self.assertEqual(other.requests, [])
                    self.assertEqual(logs.output, [
                        f'WARNING:cas_client:CAS {name} refused: HTTP {status}. It redirects to {other.url}. '
                        'Set server_url to the address that answers without a redirect'])

    def test_the_log_names_only_scheme_and_host(self):
        for location, shown in (('/login?token=secret', self.cas.url), ('//user:secret@other.example:81/x', 'http://other.example:81')):
            with self.subTest(location=location):
                self.cas.redirect_once(302, location)
                with self.assertLogs('cas_client') as logs:
                    self.client().validate_token('the-token')
                self.assertIn(f'It redirects to {shown}. ', logs.output[0])
                self.assertNotIn('secret', logs.output[0])

    def test_logout_does_not_follow_a_redirect(self):
        other = StubCas()
        self.addCleanup(other.close)
        self.cas.redirect_once(307, f'{other.url}/api/logout')
        self.assertFalse(self.client().logout())
        self.assertEqual(other.requests, [])


@unittest.skipUnless(shutil.which('openssl'), 'needs the openssl command to make a certificate')
class CertificateTest(unittest.TestCase):
    """The server has a certificate that no known authority has signed."""

    @classmethod
    def setUpClass(cls):
        folder = tempfile.TemporaryDirectory()
        cls.addClassCleanup(folder.cleanup)
        cls.certificate = str(Path(folder.name, 'certificate'))
        subprocess.run(['openssl', 'req', '-x509', '-newkey', 'rsa:2048', '-nodes', '-days', '2', '-subj', '/CN=stub',
                        '-addext', 'subjectAltName=IP:127.0.0.1', '-keyout', cls.certificate, '-out', cls.certificate + '.pem'],
                       check=True, capture_output=True)
        with open(cls.certificate, 'a') as key_and_certificate:
            key_and_certificate.write(Path(cls.certificate + '.pem').read_text())

    def setUp(self):
        self.cas = StubCas(self.certificate)
        self.addCleanup(self.cas.close)

    def client(self, **options):
        return CasClient(self.cas.url, CLIENT_ID, CLIENT_SECRET, **options)

    def test_an_unknown_certificate_is_refused(self):
        with self.assertLogs('cas_client') as logs:
            self.assertIsNone(self.client().validate_token(self.cas.issue_token()))
        self.assertEqual(logs.output, ['ERROR:cas_client:CAS token validation failed: SSLError'])
        self.assertEqual(self.cas.requests, [])

    def test_verify_ssl_can_name_the_certificate_to_trust(self):
        client = self.client(verify_ssl=self.certificate + '.pem')
        self.assertEqual(client.validate_token(self.cas.issue_token()), USER)

    def test_switching_the_check_off_is_logged_once(self):
        with mock.patch('warnings.warn'), self.assertLogs('cas_client') as logs:
            client = self.client(verify_ssl=False)
            for _ in range(2):
                self.assertEqual(client.validate_token(self.cas.issue_token()), USER)
        self.assertEqual(len(logs.output), 1)
        self.assertRegex(logs.output[0], r'^WARNING:cas_client:.*verify_ssl=False')


class StorageTest(CasClientTestCase):
    def test_nothing_is_kept_after_validation(self):
        client, token = self.client(), self.cas.issue_token()
        client.validate_token(token)
        self.assertIsNone(client.get_user_from_token(token))

    def test_cookies_set_by_the_cas_server_are_not_kept_or_sent_back(self):
        client = self.client()
        client.validate_token(self.cas.issue_token())
        client.validate_token(self.cas.issue_token())
        self.assertNotIn('Cookie', self.cas.requests[-1]['headers'])
        self.assertEqual(len(client._session.cookies), 0)


class TokenCacheTest(CasClientTestCase):
    def cached(self, **options):
        client, token = self.client(**{'token_cache_ttl': 60, **options}), self.cas.issue_token()
        self.assertEqual(client.validate_token(token), USER)
        return client, token

    def test_the_option_keeps_the_user_for_the_middleware(self):
        client, token = self.cached()
        self.assertEqual(client.get_user_from_token(token), USER)

    def test_validate_token_never_answers_from_the_cache(self):
        client, token = self.cached()
        self.assertIsNone(client.validate_token(token))

    def test_a_refused_token_is_not_cached(self):
        client = self.client(token_cache_ttl=60)
        client.validate_token('unknown')
        self.assertIsNone(client.get_user_from_token('unknown'))

    def test_entries_are_keyed_by_sha256_and_never_hold_the_token(self):
        client, token = self.cached()
        self.assertEqual(list(client._token_cache._entries), [hashlib.sha256(token.encode()).hexdigest()])
        self.assertNotIn(token, repr(client._token_cache._entries))

    def test_expired_entries_are_purged_without_being_read(self):
        with mock.patch('cas_client.client.time') as clock:
            clock.time.return_value = clock.monotonic.return_value = 1_000
            client, first = self.cached()
            clock.monotonic.return_value = 1_061
            second = self.cas.issue_token()
            client.validate_token(second)
            self.assertEqual(len(client._token_cache._entries), 1)
            self.assertIsNone(client.get_user_from_token(first))
            self.assertEqual(client.get_user_from_token(second), USER)

    def test_the_number_of_entries_is_bounded(self):
        client = self.client(token_cache_ttl=60)
        client._token_cache._max_entries = 3
        tokens = [self.cas.issue_token() for _ in range(5)]
        for token in tokens:
            client.validate_token(token)
        self.assertEqual([client.get_user_from_token(t) is not None for t in tokens],
                         [False, False, True, True, True])

    def test_logout_evicts_the_entry(self):
        client, token = self.cached()
        client.logout(token)
        self.assertIsNone(client.get_user_from_token(token))

    def test_changing_a_returned_user_does_not_change_the_entry(self):
        client, token = self.cached()
        client.get_user_from_token(token)['username'] = 'mallory'
        self.assertEqual(client.get_user_from_token(token), USER)

    def test_several_threads_can_use_it_at_the_same_time(self):
        cache = _TokenCache(60, max_entries=50)

        def use(thread):
            for i in range(thread, 5_000):
                cache.put(f'token {i % 100}', USER)
                cache.get(f'token {(i + 50) % 100}')
                cache.evict(f'token {(i + 25) % 100}')

        self.addCleanup(sys.setswitchinterval, sys.getswitchinterval())
        sys.setswitchinterval(1e-6)
        with ThreadPoolExecutor(8) as threads:
            list(threads.map(use, range(8)))
        self.assertLessEqual(len(cache._entries), 50)


class SignatureTest(CasClientTestCase):
    def signature_sent(self, **options):
        self.client(**options).validate_token(self.cas.issue_token())
        return self.cas.requests[-1]['headers'].get('X-Signature')

    def test_no_signature_is_sent_without_a_secret(self):
        with self.assertLogs('cas_client', 'WARNING'):
            self.assertIsNone(self.signature_sent(enable_signature_validation=True))

    def test_the_configured_secret_signs_the_request(self):
        signature = self.signature_sent(enable_signature_validation=True, signature_secret='s3cret')
        sent = self.cas.requests[-1]
        payload = '|'.join(['POST', '/api/sso/validate', sent['body'], sent['headers']['X-Timestamp'], CLIENT_ID])
        expected = hmac.new(b's3cret', payload.encode(), hashlib.sha256).hexdigest()
        self.assertEqual(signature, f'sha256={expected}')

    def test_signing_is_off_by_default(self):
        self.assertIsNone(self.signature_sent(signature_secret='s3cret'))


class LoggingTest(CasClientTestCase):
    def test_a_refusal_logs_the_status_only(self):
        self.cas.reply_once({'error': 'refused', 'user': USER}, 401)
        with self.assertLogs('cas_client') as logs:
            self.client().validate_token('the-token')
        self.assertEqual(logs.output, ['WARNING:cas_client:CAS token validation refused: HTTP 401'])

    def test_an_exception_logs_its_class_only(self):
        self.cas.close()
        for call in (lambda c: c.validate_token('the-token'), lambda c: c.logout('the-token'),
                     lambda c: c.generate_sso_token('asha')):
            with self.assertLogs('cas_client') as logs:
                call(CasClient(self.cas.url, CLIENT_ID, CLIENT_SECRET))
            self.assertRegex(logs.output[0], r'^ERROR:cas_client:CAS [\w ]+ failed: ConnectionError$')


class PublicApiTest(CasClientTestCase):
    def test_login_url_sends_only_the_client_id_and_prefers_the_public_host(self):
        self.assertEqual(self.client(public_url='https://sso.example.test/').get_login_url('/ignored'),
                         'https://sso.example.test/sso/login?client_id=test-client')

    def test_generate_sso_token_returns_the_reply(self):
        self.assertIn('token', self.client().generate_sso_token('asha'))

    def test_the_package_does_not_need_django_or_flask(self):
        code = ("import sys; sys.modules['django'] = sys.modules['flask'] = None; "
                'import cas_client.middleware as m; m.DjangoCasMiddleware; m.flask_cas_required')
        subprocess.run([sys.executable, '-c', code], check=True)


if __name__ == '__main__':
    unittest.main()
