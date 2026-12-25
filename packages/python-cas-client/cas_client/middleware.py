"""
Django and Flask middleware for CAS SSO authentication.
"""

import logging
from typing import Optional, List
from urllib.parse import quote

logger = logging.getLogger('cas_client')


def _login_redirect(login_url: str, path: str) -> str:
    """Link to the login page that carries the requested path as ``return_url``.

    A path that a browser could read as another site (``//host``, ``/\\host``) or
    that holds control characters is replaced by ``/``.
    """
    leaves_site = path[:1] != '/' or path[1:2] in ('/', '\\')
    if leaves_site or any(ord(c) < 32 or ord(c) == 127 for c in path):
        path = '/'
    return f'{login_url}?return_url={quote(path)}'


# =============================================================================
# Django Middleware
# =============================================================================

class DjangoCasMiddleware:
    """
    Django middleware for CAS authentication.

    Add to MIDDLEWARE in settings.py:
        'cas_client.middleware.DjangoCasMiddleware',

    Configure in settings.py:
        CAS_CLIENT = CasClient(...)
        CAS_PROTECTED_PATHS = ['/dashboard', '/admin']
        CAS_LOGIN_URL = '/auth/login'

    If the application runs under a prefix such as ``/app``, CAS_LOGIN_URL needs it
    (``/app/auth/login``). CAS_PROTECTED_PATHS works with and without it.

    A request that signs in with a Bearer token gets a new session id, and the
    user is stored in the Django session as ``cas_user``. The token is not stored.
    """

    def __init__(self, get_response):
        self.get_response = get_response

    def __call__(self, request):
        from django.conf import settings
        from django.shortcuts import redirect
        from django.http import JsonResponse

        protected_paths = getattr(settings, 'CAS_PROTECTED_PATHS', [])
        login_url = getattr(settings, 'CAS_LOGIN_URL', '/auth/login')
        cas_client = getattr(settings, 'CAS_CLIENT', None)

        # `path` starts with the prefix the application runs under, `path_info` does not.
        is_protected = any(path.startswith(p) for p in protected_paths for path in (request.path, request.path_info))

        if is_protected:
            cas_user = request.session.get('cas_user')

            # Check Bearer token if no session user
            if not cas_user and cas_client:
                auth_header = request.META.get('HTTP_AUTHORIZATION', '')
                if auth_header.startswith('Bearer '):
                    token = auth_header[7:]
                    cas_user = cas_client.get_user_from_token(token)
                    if not cas_user:
                        cas_user = cas_client.validate_token(token)
                    if cas_user:
                        # An id that was planted before this sign-in must not work after it.
                        request.session.cycle_key()
                        request.session['cas_user'] = cas_user

            if cas_user:
                request.cas_user = cas_user
            else:
                if request.content_type == 'application/json':
                    return JsonResponse({'error': 'Authentication required'}, status=401)
                return redirect(_login_redirect(login_url, request.path))

        response = self.get_response(request)
        return response


def django_role_required(*roles: str):
    """
    Django decorator to require one of these roles.

    One System sends no roles. Everybody is refused unless your application has added
    ``roles``, a list of strings, to the user that it stores in the session.

    Usage:
        @django_role_required('admin', 'manager')
        def admin_view(request):
            ...
    """
    from functools import wraps

    def decorator(view_func):
        @wraps(view_func)
        def wrapper(request, *args, **kwargs):
            from django.http import JsonResponse

            cas_user = getattr(request, 'cas_user', None) or request.session.get('cas_user')
            if not cas_user:
                return JsonResponse({'error': 'Authentication required'}, status=401)

            user_roles = set(cas_user.get('roles', []))
            if not user_roles & set(roles):
                return JsonResponse({'error': 'Insufficient permissions'}, status=403)

            return view_func(request, *args, **kwargs)
        return wrapper
    return decorator


# =============================================================================
# Flask Middleware / Decorators
# =============================================================================

def flask_cas_required(cas_client):
    """
    Flask decorator for CAS authentication.

    Usage:
        from cas_client.middleware import flask_cas_required

        @app.route('/dashboard')
        @flask_cas_required(cas)
        def dashboard():
            user = flask.g.cas_user
            return flask.jsonify(username=user['username'])

    A request that signs in with a Bearer token starts from an empty session, with a
    new id if the session is kept on the server, and the user is stored in it as
    ``cas_user``. The token is not stored.
    """
    from functools import wraps

    def decorator(f):
        @wraps(f)
        def wrapper(*args, **kwargs):
            import flask

            cas_user = flask.session.get('cas_user')
            if cas_user:
                flask.g.cas_user = cas_user
                return f(*args, **kwargs)

            # Check Bearer token
            auth = flask.request.headers.get('Authorization', '')
            if auth.startswith('Bearer '):
                token = auth[7:]
                user = cas_client.get_user_from_token(token)
                if not user:
                    user = cas_client.validate_token(token)
                if user:
                    flask.g.cas_user = user
                    # Nothing planted in the session before this sign-in may survive it.
                    flask.session.clear()
                    flask.session['cas_user'] = user
                    # A session on the server also has an id. This comes last, because Flask-Session
                    # does nothing for an empty session.
                    renew_id = getattr(flask.current_app.session_interface, 'regenerate', None)
                    if renew_id:
                        renew_id(flask.session)
                    return f(*args, **kwargs)

            if flask.request.is_json:
                return flask.jsonify({'error': 'Authentication required'}), 401
            login_url = flask.current_app.config.get('CAS_LOGIN_URL', '/auth/login')
            return flask.redirect(_login_redirect(login_url, flask.request.path))
        return wrapper
    return decorator


def flask_role_required(cas_client, *roles: str):
    """
    Flask decorator to require one of these roles.

    One System sends no roles. Everybody is refused unless your application has added
    ``roles``, a list of strings, to the user that it stores in the session.

    Usage:
        @app.route('/admin')
        @flask_cas_required(cas)
        @flask_role_required(cas, 'admin')
        def admin():
            ...
    """
    from functools import wraps

    def decorator(f):
        @wraps(f)
        def wrapper(*args, **kwargs):
            import flask

            cas_user = getattr(flask.g, 'cas_user', None) or flask.session.get('cas_user')
            if not cas_user:
                return flask.jsonify({'error': 'Authentication required'}), 401

            if not cas_client.user_has_any_role(cas_user, list(roles)):
                return flask.jsonify({'error': 'Insufficient permissions'}), 403

            return f(*args, **kwargs)
        return wrapper
    return decorator
