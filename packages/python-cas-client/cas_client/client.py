"""
CAS SSO Client for Python
Provides SSO authentication, token validation and role checks.
"""

import hashlib
import hmac
import json
import threading
import time
import logging
from collections import OrderedDict
from http.cookiejar import DefaultCookiePolicy
from typing import Optional, Dict, List, Any, Union
from urllib.parse import urlencode, urljoin, urlsplit

import requests

logger = logging.getLogger('cas_client')


class _TokenCache:
    """Users of recently validated tokens, keyed by SHA-256 of the token.

    Only used when ``token_cache_ttl`` is set. Every entry lives equally long, so
    the oldest entry is always the next to expire.
    """

    def __init__(self, ttl: float, max_entries: int = 10_000):
        self._ttl = ttl
        self._max_entries = max_entries
        self._entries: 'OrderedDict[str, tuple]' = OrderedDict()
        self._lock = threading.Lock()

    def put(self, token: str, user: Dict[str, Any]) -> None:
        if self._ttl <= 0:
            return
        key = self._key(token)
        with self._lock:
            self._purge()
            self._entries[key] = (time.monotonic() + self._ttl, dict(user))
            self._entries.move_to_end(key)
            while len(self._entries) > self._max_entries:
                self._entries.popitem(last=False)

    def get(self, token: str) -> Optional[Dict[str, Any]]:
        with self._lock:
            self._purge()
            entry = self._entries.get(self._key(token))
        return dict(entry[1]) if entry else None

    def evict(self, token: str) -> None:
        with self._lock:
            self._purge()
            self._entries.pop(self._key(token), None)

    def _purge(self) -> None:
        now = time.monotonic()
        while self._entries and next(iter(self._entries.values()))[0] <= now:
            self._entries.popitem(last=False)

    @staticmethod
    def _key(token: str) -> str:
        return hashlib.sha256(token.encode()).hexdigest()


def _is_user(user: Any) -> bool:
    return (isinstance(user, dict) and user.get('id') not in (None, '')
            and isinstance(user.get('username'), str) and user['username'] != '')


class CasClient:
    """
    CAS SSO Client for Python applications.

    Args:
        server_url: CAS server URL (e.g., https://your-cas-server.com). Used as
            the internal/back-channel base for server-to-server calls
            (token validation, logout, token generation).
        client_id: Registered client ID
        client_secret: Registered client secret
        callback_url: Your callback address, for your own use: One System takes
            the one you registered
        public_url: Public, browser-facing CAS base URL used ONLY when building
            the browser login redirect (``get_login_url``). In split-horizon
            deployments the browser must reach CAS at a public host while the
            server reaches it at a different internal host. Optional; when empty
            the login URL falls back to ``server_url`` (single-url dev).
        signature_secret: HMAC signature secret (optional). There is no default:
            without a secret, requests are sent unsigned.
        enable_signature_validation: Enable HMAC request signing (default: False).
            One System ignores the signature.
        timeout: Request timeout in seconds (default: 30)
        verify_ssl: Verify SSL certificates (default: True). To trust your own
            certificate authority, give the path of its certificate file (PEM).
        token_cache_ttl: Seconds to remember the user of a validated token, so the
            Django and Flask helpers accept the same ``Authorization: Bearer``
            token again (default: 0, off). While an entry lives, anyone holding a
            copy of that token can sign in with it, including a copy taken from
            your callback URL.
    """

    def __init__(
        self,
        server_url: str,
        client_id: str,
        client_secret: str,
        callback_url: str = '',
        public_url: str = '',
        signature_secret: str = '',
        enable_signature_validation: bool = False,
        timeout: int = 30,
        verify_ssl: Union[bool, str] = True,
        token_cache_ttl: int = 0,
    ):
        if not server_url:
            raise ValueError('server_url is required')
        if not client_id:
            raise ValueError('client_id is required')
        if not client_secret:
            raise ValueError('client_secret is required')

        self.config = {
            'server_url': server_url.rstrip('/'),
            # Public/browser-facing base for the login redirect only. Falls back
            # to server_url when not provided so single-url setups are unchanged.
            'public_url': (public_url or '').rstrip('/'),
            'client_id': client_id,
            'client_secret': client_secret,
            'callback_url': callback_url,
            'signature_secret': signature_secret or '',
            'enable_signature_validation': enable_signature_validation,
            'timeout': timeout,
            'verify_ssl': verify_ssl,
            'token_cache_ttl': token_cache_ttl,
        }
        if enable_signature_validation and not signature_secret:
            logger.warning('CAS request signing is on but signature_secret is empty: requests are sent unsigned')
        if verify_ssl is False:
            logger.warning('CAS certificates are not checked (verify_ssl=False): another server could receive the '
                           'client secret. To trust your own certificate authority, set verify_ssl to the path '
                           'of its certificate file')

        self._session = requests.Session()
        self._session.headers.update({'Content-Type': 'application/json'})
        self._session.verify = verify_ssl
        self._session.timeout = timeout
        # These calls carry no user state, so cookies the CAS server sets are dropped.
        self._session.cookies.set_policy(DefaultCookiePolicy(allowed_domains=[]))

        self._token_cache = _TokenCache(token_cache_ttl)

    def get_login_url(self, return_url: Optional[str] = None) -> str:
        """Generate CAS SSO login URL.

        The CAS server expects only ``client_id`` on the login redirect; it
        looks up the client's registered callback URL server-side and appends
        the token to it (``{callback_url}?token={JWT}``).

        This is the URL the user's BROWSER is redirected to, so it is built from
        ``public_url`` when configured (the public, browser-facing CAS host),
        falling back to ``server_url`` otherwise. Server-to-server calls still
        use ``server_url`` (the internal back-channel host).

        Args:
            return_url: Not sent (the registered callback URL is always used).
                Accepted for backwards compatibility.

        Returns:
            Full CAS login URL string
        """
        params = {
            'client_id': self.config['client_id'],
        }
        base = self.config['public_url'] or self.config['server_url']
        return f"{base}/sso/login?{urlencode(params)}"

    def generate_sso_token(self, username: str) -> Optional[Dict[str, Any]]:
        """Generate SSO token for a user via client credentials.

        The token is returned for immediate use. The SDK does not keep it, and
        you should not store or log it either.

        Args:
            username: Username to generate token for

        Returns:
            Token data dict with 'token' and 'redirect_url', or None
        """
        try:
            timestamp = int(time.time())
            request_data = {
                'client_id': self.config['client_id'],
                'client_secret': self.config['client_secret'],
                'username': username,
            }

            headers = {
                'X-Client-ID': self.config['client_id'],
                'X-Timestamp': str(timestamp),
            }

            if self.config['enable_signature_validation'] and self.config['signature_secret']:
                headers['X-Signature'] = self._generate_signature(
                    'POST', '/api/sso/token', request_data, timestamp
                )

            response = self._session.post(
                f"{self.config['server_url']}/api/sso/token",
                json=request_data,
                headers=headers,
                timeout=self.config['timeout'],
                allow_redirects=False,
            )

            if response.status_code == 200:
                data = response.json()
                if 'token' in data:
                    return data

            logger.warning('CAS SSO token generation refused: HTTP %s%s',
                           response.status_code, self._redirect_hint(response))
            return None
        except Exception as e:
            logger.error('CAS SSO token generation failed: %s', type(e).__name__)
            return None

    def validate_token(self, token: str) -> Optional[Dict[str, Any]]:
        """Validate SSO token with CAS server.

        Always asks the server and never answers from the cache. The server
        accepts each token once, so a replayed callback URL returns None. The
        token has no use after this call: keep the user in your session, not the
        token.

        Args:
            token: JWT token to validate

        Returns:
            User data dict with at least ``id`` and ``username``, or None. For a
            linked account it also has ``is_linked``: then ``username`` and
            ``email`` both hold the name of the account in your application.
        """
        try:
            timestamp = int(time.time())
            request_data = {
                'token': token,
                'client_id': self.config['client_id'],
                'client_secret': self.config['client_secret'],
            }

            headers = {
                'X-Client-ID': self.config['client_id'],
                'X-Timestamp': str(timestamp),
            }

            if self.config['enable_signature_validation'] and self.config['signature_secret']:
                headers['X-Signature'] = self._generate_signature(
                    'POST', '/api/sso/validate', request_data, timestamp
                )

            response = self._session.post(
                f"{self.config['server_url']}/api/sso/validate",
                json=request_data,
                headers=headers,
                timeout=self.config['timeout'],
                allow_redirects=False,
            )

            if response.status_code == 200:
                data = response.json()
                # Success is exactly {"valid": true, "user": {"id": ..., "username": "...", ...}}.
                # A missing or merely truthy "valid" is a failure.
                if isinstance(data, dict) and data.get('valid') is True and _is_user(data.get('user')):
                    self._token_cache.put(token, data['user'])
                    return data['user']

            logger.warning('CAS token validation refused: HTTP %s%s',
                           response.status_code, self._redirect_hint(response))
            return None
        except Exception as e:
            logger.error('CAS token validation failed: %s', type(e).__name__)
            return None

    def get_user_from_token(self, token: str) -> Optional[Dict[str, Any]]:
        """Get cached user data from token.

        Returns None unless ``token_cache_ttl`` is set. This is for the Bearer
        branch of the Django and Flask helpers. Never use it in a login callback:
        it answers for tokens that were already used.

        Args:
            token: JWT token

        Returns:
            Cached user data or None
        """
        return self._token_cache.get(token)

    def logout(self, token: Optional[str] = None) -> bool:
        """Logout from CAS server.

        The call comes from your server, not from the user's browser, so it does
        not end the user's session at One System. End your own session first. To
        end the other one too, send the browser to ``{CAS URL}/auth/logout``,
        where the person confirms it.

        Args:
            token: Token to remove from the opt-in cache. It is not sent to the
                server, and there is no need to keep a token just for this call.

        Returns:
            True if successful
        """
        try:
            if token:
                self._token_cache.evict(token)

            response = self._session.post(
                f"{self.config['server_url']}/api/logout",
                timeout=self.config['timeout'],
                allow_redirects=False,
            )
            return response.status_code == 200
        except Exception as e:
            logger.error('CAS logout failed: %s', type(e).__name__)
            return False

    @staticmethod
    def user_has_role(user: Dict[str, Any], role: str) -> bool:
        """Check if user has a specific role.

        One System sends no roles. The check fails unless your application has added
        ``roles``, a list of strings, to the user that it stores in the session.
        """
        return role in (user.get('roles') or [])

    @staticmethod
    def user_has_any_role(user: Dict[str, Any], roles: List[str]) -> bool:
        """Check if user has any of the specified roles."""
        user_roles = set(user.get('roles') or [])
        return bool(user_roles & set(roles))

    @staticmethod
    def user_has_all_roles(user: Dict[str, Any], roles: List[str]) -> bool:
        """Check if user has all specified roles."""
        user_roles = set(user.get('roles') or [])
        return set(roles).issubset(user_roles)

    @staticmethod
    def _redirect_hint(response: requests.Response) -> str:
        """Empty unless the reply is a redirect. The full address stays out of the log: it can hold the token."""
        if not response.is_redirect:
            return ''
        target = urlsplit(urljoin(response.url, response.headers['Location']))
        host = target.netloc.rpartition('@')[2]
        return (f'. It redirects to {target.scheme}://{host}. '
                'Set server_url to the address that answers without a redirect')

    def _generate_signature(self, method: str, uri: str, data: dict, timestamp: int) -> str:
        """Generate HMAC SHA-256 signature for request."""
        body = json.dumps(data)
        payload = '|'.join([method, uri, body, str(timestamp), self.config['client_id']])
        secret = self.config['signature_secret']
        signature = hmac.new(secret.encode(), payload.encode(), hashlib.sha256).hexdigest()
        return f'sha256={signature}'
