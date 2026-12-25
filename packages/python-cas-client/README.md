# Python CAS Client

A Python package for seamless integration with **One System** CAS (Central Authentication Service) SSO servers. Works with Django, Flask, FastAPI, and any Python framework.

**Requirements:** Python 3.9+ and `requests >= 2.32.4`. The optional `[django]` extra requires Django 4.2+, and the `[flask]` extra requires Flask 3.0+.

## Features

- 🔐 **Single sign-on**: your server checks the token of each sign-in with One System
- 🐍 **Django and Flask**: a middleware for Django, decorators for Flask
- 👥 **Role checks**: decorators for the roles that your application gives to its users
- 📦 **Type hints** for your editor
- 🔄 **Optional token cache**: in memory and off by default; see [What this SDK stores](#what-this-sdk-stores)

## Installation

```bash
pip install cas-system-client

# With Django support
pip install cas-system-client[django]

# With Flask support
pip install cas-system-client[flask]
```

## Quick Start

### 1. Initialize the Client

```python
from cas_client import CasClient

cas = CasClient(
    server_url='https://your-cas-server.com',
    client_id='your_client_id',
    client_secret='your_client_secret',
    callback_url='https://your-app.com/cas/callback',
)
```

### How the One System SSO flow works

1. Send the browser to `cas.get_login_url()` — this redirects to
   `GET {server_url}/sso/login?client_id=...`.
2. One System authenticates the user and redirects back to your registered
   `callback_url` with a single-use JWT appended as `?token=<JWT>`.
3. In your callback, call `cas.validate_token(token)`. The client validates the
   token **server-to-server** (sending `client_id` + `client_secret`) and returns
   the user dict `{id, username, email}` on success, or `None`. Tokens are
   single-use — validate once, then rely on your framework session.
4. Store the user in your session, not the token. Give the session a new id, so that
   an id planted before the login does not work after it. The samples below show how.

### 2. Django

```python
# settings.py
import os
from cas_client import CasClient

CAS_CLIENT = CasClient(
    server_url=os.environ['CAS_SERVER_URL'],
    client_id=os.environ['CAS_CLIENT_ID'],
    client_secret=os.environ['CAS_CLIENT_SECRET'],
    callback_url=os.environ['CAS_CALLBACK_URL'],
)
CAS_PROTECTED_PATHS = ['/dashboard', '/admin']
CAS_LOGIN_URL = '/auth/login'

MIDDLEWARE = [
    ...
    'django.contrib.sessions.middleware.SessionMiddleware',
    'cas_client.middleware.DjangoCasMiddleware',  # after SessionMiddleware
]
```

```python
# views.py
from django.conf import settings
from django.http import HttpResponse, JsonResponse
from django.shortcuts import redirect
from django.views.decorators.http import require_POST
from cas_client.middleware import django_role_required

# The One System ids of your administrators. Read them from your own database.
ADMINISTRATORS = {7, 12}


def login(request):
    return redirect(settings.CAS_CLIENT.get_login_url())


def callback(request):
    # A token works once: store the user, not the token.
    user = settings.CAS_CLIENT.validate_token(request.GET.get('token', ''))
    if not user:
        return HttpResponse('Sign-in failed', status=401)
    if user['id'] in ADMINISTRATORS:
        user['roles'] = ['admin']

    # A new session id: one planted in the browser before the sign-in must not work after it.
    request.session.cycle_key()
    request.session['cas_user'] = user
    return redirect('/dashboard')


@require_POST
def logout(request):
    request.session.flush()
    return redirect('/')


def dashboard(request):
    return JsonResponse({'user': request.cas_user})


@django_role_required('admin')
def admin_panel(request):
    return JsonResponse({'administrator': request.cas_user['username']})
```

```python
# urls.py
from django.urls import path
from . import views

urlpatterns = [
    path('auth/login', views.login),
    path('cas/callback', views.callback),  # the callback address that you registered at One System
    path('auth/logout', views.logout),
    path('dashboard', views.dashboard),
    path('admin', views.admin_panel),
]
```

The middleware protects every address that begins with one of the `CAS_PROTECTED_PATHS`. If your
application runs under a prefix such as `/app`, you can write the paths with or without it. The
login address needs it: `CAS_LOGIN_URL = '/app/auth/login'`.

### 3. Flask

```python
import os
from datetime import timedelta

import flask
from cas_client import CasClient
from cas_client.middleware import flask_cas_required, flask_role_required

app = flask.Flask(__name__)
app.secret_key = os.environ['FLASK_SECRET_KEY']
# How long a session cookie works. The reason is in the text below.
app.config['PERMANENT_SESSION_LIFETIME'] = timedelta(hours=8)

cas = CasClient(
    server_url=os.environ['CAS_SERVER_URL'],
    client_id=os.environ['CAS_CLIENT_ID'],
    client_secret=os.environ['CAS_CLIENT_SECRET'],
)

# The One System ids of your administrators. Read them from your own database.
ADMINISTRATORS = {7, 12}


# People who are not signed in are sent here. app.config['CAS_LOGIN_URL'] can name another address.
@app.get('/auth/login')
def login():
    return flask.redirect(cas.get_login_url())


# The callback address that you registered at One System
@app.get('/cas/callback')
def callback():
    # A token works once: store the user, not the token.
    user = cas.validate_token(flask.request.args.get('token', ''))
    if not user:
        return 'Sign-in failed', 401
    if user['id'] in ADMINISTRATORS:
        user['roles'] = ['admin']

    # Nothing planted in the session before the sign-in may survive it.
    flask.session.clear()
    flask.session['cas_user'] = user
    # Only with Flask-Session: give the session a new id, too.
    # app.session_interface.regenerate(flask.session)
    return flask.redirect('/dashboard')


@app.post('/auth/logout')
def logout():
    flask.session.clear()
    return flask.redirect('/')


@app.get('/dashboard')
@flask_cas_required(cas)
def dashboard():
    return flask.jsonify(user=flask.g.cas_user)


@app.get('/admin')
@flask_cas_required(cas)
@flask_role_required(cas, 'admin')
def admin():
    return 'Admin area'
```

**A copy of the cookie.** Flask keeps the session in a signed cookie, not on your server. Signing
out deletes the cookie in the browser, but a copy of it still works: for 31 days, unless you set
`PERMANENT_SESSION_LIFETIME` to a shorter time as above. After that time, people sign in again.
To end a session at once, keep sessions on your server, for example with Flask-Session.

**Sessions on your server.** The cookie then holds only a session id, and `flask.session.clear()`
does not change it. Somebody who planted an id in the browser before the sign-in would share the
session after it. Flask-Session 0.7 and newer can give the session a new id: use the line with
`regenerate` in the callback above. `flask_cas_required` does the same when a request signs in with
a Bearer token. If your extension has no `session_interface.regenerate`, make sure in another way
that a sign-in gets a new session id.

### 4. Roles, linked accounts, return address and sign-out

**Roles.** One System does not send roles. Role checks refuse everybody unless your application
adds a role to the user itself. The callbacks above do that for people who sign in with the
browser. A user who signs in with a Bearer token gets no role, so a role check answers `403`.

**Linked accounts.** People can connect their One System account with an account they already have
in your application. One System then sends the name of that account in both `username` and
`email`, together with `is_linked: true`. So `email` is not always an address. Look for an existing
account of your own by name only if `is_linked` is `True`; otherwise recognise people by `id`,
which never changes.

**The requested page.** One System always returns to the callback address that you registered. The
middleware and the decorator add the path that somebody asked for to your login address, as
`return_url`. To go back there, keep it in the session when `/auth/login` is called, and use it at
the end of the callback. In Flask, read it before `flask.session.clear()`. Accept only a path that
starts with `/` and a letter or digit, because anybody can write another address there.

**Signing out** of your application does not end the session at One System. To end that too, send
the browser to `{CAS URL}/auth/logout`, where the person confirms it.

### 5. Other calls

```python
# Issue a token for a person. One System accepts this only from server addresses that it knows.
token_data = cas.generate_sso_token('john_doe')

# Check a token
user = cas.validate_token(token)

# Check a role that your application added to the user
if user and cas.user_has_role(user, 'admin'):
    print('User is admin')
```

## API Reference

| Method | Description |
|--------|-------------|
| `get_login_url()` | The address that starts a sign-in. `get_login_url(return_url)` gives the same: the argument is not sent |
| `generate_sso_token(username)` | Generate SSO token |
| `validate_token(token)` | Validate the token with the server. Returns the user as a dict with at least `id` and `username`, or `None`. Never answers from the cache |
| `get_user_from_token(token)` | Get cached user data; `None` unless `token_cache_ttl` is set. Never use it in a login callback |
| `logout(token=None)` | Remove `token` from the cache if you pass it, and call `POST /api/logout`. The call comes from your server, so it does not end the session in the browser |
| `user_has_role(user, role)` | Does the user have this role? The roles come from your application |
| `user_has_any_role(user, roles)` | Does the user have one of these roles? |
| `user_has_all_roles(user, roles)` | Does the user have all of these roles? |

## The connection to One System

- **Address.** Use the address that answers directly, usually the one with `https://`. The client
  does not follow redirects, because they would hand token and client secret to another server. If
  there is one, the sign-in fails, and the log names the server it leads to.
- **Certificates** are checked. If your CAS server uses a private certificate authority, give the
  path of its certificate file: `CasClient(..., verify_ssl='/etc/ssl/my-ca.pem')`. With
  `verify_ssl=False` nothing is checked, so another server could receive the client secret. The
  client then logs a warning.
- **Signature.** `enable_signature_validation` and `signature_secret` add an `X-Signature` header to
  the requests. One System ignores it.

## What this SDK stores

The SSO token is never stored or logged. Log lines hold an HTTP status or an error class.

| Where | What | How long | How to turn it off |
|-------|------|----------|--------------------|
| Your Django session, key `cas_user`. Django keeps sessions in your database unless you chose another engine | The user as sent by the server: id, username, email | Until logout or expiry. Django keeps expired rows until you run `manage.py clearsessions` | `DjangoCasMiddleware` writes it only when a request signs in with `Authorization: Bearer`. What your own callback stores is up to you |
| Your Flask session, key `cas_user`. By default this is a cookie in the user's browser: signed, but readable | The same user | Until logout or until the browser closes; longer if you make sessions permanent. A copy of the cookie works for 31 days, also after the logout, unless you shorten `PERMANENT_SESSION_LIFETIME` | `flask_cas_required` writes it only when a request signs in with `Authorization: Bearer`. To keep it off the browser, use a server-side session extension |
| Memory of your process | Nothing by default. With `token_cache_ttl`: the user, under the SHA-256 of the token, for at most 10,000 tokens | `token_cache_ttl` seconds, or until `logout(token)`. Expired entries are deleted when the cache is next used | Leave `token_cache_ttl` at 0 |

### The token cache

Set `token_cache_ttl` only if your API clients send the same SSO token as
`Authorization: Bearer` on every call and cannot keep cookies:

```python
cas = CasClient(..., token_cache_ttl=600)  # seconds
```

`DjangoCasMiddleware` and `flask_cas_required` then accept a token again for that long
after it was validated. The risk: tokens arrive in your callback URL, so they are in
browser histories and access logs, and during that time a copy signs its holder in.
Choose a short time. Each process has its own cache, so with several workers a repeated
token can still be refused.

## Upgrading

Changes since 2.0.0:

- **Django: protected paths work under a prefix.** When an application ran under a prefix such as
  `/app` (`SCRIPT_NAME`), `CAS_PROTECTED_PATHS = ['/dashboard']` protected nothing. Now you can write
  the paths with or without the prefix. Check that `CAS_LOGIN_URL` contains it.
- **Redirects are not followed.** If `server_url` redirects, for example from `http://` to
  `https://`, enter the address it leads to.
- **A reply without `id` or `username` is refused.**
- **`verify_ssl=False` logs a warning.**
- **The token cache is off by default.** Earlier versions accepted a token again for 60 minutes.
  Now a Bearer token signs in once, and the session cookie of that response carries the
  following requests. `token_cache_ttl=3600` restores the old behaviour, with the risk
  described above. Without it, `get_user_from_token()` returns `None`.
- **No default signature secret.** With `enable_signature_validation=True` but no
  `signature_secret`, requests are now sent unsigned and a warning is logged. Earlier
  versions signed with the public string `default-signature-secret`. One System ignores
  the signature.
- **A Bearer sign-in starts a new session.** Django gives the session a new id and keeps
  its data. In Flask the session is emptied first, and Flask-Session 0.7 or newer gives it
  a new id.
- **`return_url` is URL-encoded** in the redirect to your login page. Read it with
  `request.GET['return_url']` or `flask.request.args['return_url']`, which decode it. A
  path that a browser could read as another site, such as `//example.com`, becomes `/`.
- **Only `"valid": true` with a user object counts as a success.** Before, any non-empty
  value of `valid` was accepted.
- **Log messages changed.** They no longer include exception texts, and a refused token is
  now logged as a warning with its HTTP status.
- **Cookies set by the CAS server are dropped** instead of being kept and sent back.

## Development

```bash
pip install -e ".[django,flask]"
python -m unittest
```

## License

MIT
