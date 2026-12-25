# rust-cas-client

A small, framework-agnostic Rust client for the **One System CAS** SSO protocol.
It is the Rust counterpart to the `@cas-system/node-cas-client`, `cas-client`
(Python), and Java/.NET SDKs in this repo.

The crate does two things:

1. **Build the login redirect** — `{CAS_BASE}/sso/login?client_id=ID`.
2. **Validate the single-use token server-to-server** — POST
   `{token, client_id, client_secret}` to `{CAS_BASE}/api/validate-token` and
   parse the returned user.

The `client_secret` is only ever used server-side and is never exposed to the
browser.

## Install

```toml
[dependencies]
rust-cas-client = "1.0"
```

## Usage

```rust
use rust_cas_client::{CasClient, CasConfig};

let cas = CasClient::new(CasConfig {
    server_url: std::env::var("CAS_BASE_URL").unwrap(),       // server-side origin
    public_url: String::new(),                                // set it if browsers reach CAS at another address
    client_id: std::env::var("CAS_CLIENT_ID").unwrap(),       // e.g. "rust-sample"
    client_secret: std::env::var("CAS_CLIENT_SECRET").unwrap(),
    callback_url: std::env::var("CAS_CALLBACK_URL").unwrap(), // browser-facing
})?;

// 1) Redirect the browser here:
let url = cas.login_url()?;        // -> {CAS_BASE}/sso/login?client_id=rust-sample

// 2) At the callback (?token=...), validate exactly once:
if let Some(user) = cas.validate_token(&token).await? {
    // create your own application session for `user`, and give it a new session id:
    // an id planted in the browser before the login must not work after it
}
```

## Roles, linked accounts and sign-out

**Roles.** One System does not send roles, so `user.roles` is always empty. Role checks refuse
everybody unless your application adds a role to the user itself. Do that in the callback, before
you store the user in your session.

**Linked accounts.** People can connect their One System account with an account they already have
in your application. One System then sends the name of that account in both `username` and
`email`, together with `is_linked: true`. So `email` is not always an address. Look for an existing
account of your own by name only if `user.is_linked` is `true`; otherwise recognise people by `id`,
which never changes.

**Signing out** of your application does not end the session at One System. To end that too, send
the browser to `{CAS URL}/auth/logout`, where the person confirms it.

## API

| Method | Description |
| --- | --- |
| `CasClient::new(CasConfig)` | Construct; errors if required fields are empty. |
| `login_url()` | Build `{CAS_BASE}/sso/login?client_id=ID`. |
| `validate_token(&token)` | Server-to-server validation → `Some(CasUser)` / `None`. |
| `logout()` | Calls `POST /api/logout`. The call comes from your server, so it does not end the session in the browser. |
| `client_id()` / `callback_url()` | Config accessors. |

`CasUser` exposes `id`, `username`, `email`, `is_linked` and `roles`.

## Notes

- The CAS token is **single-use** — call `validate_token` exactly once per
  callback, then trust your own session.
- `validate_token` POSTs `{token, client_id, client_secret}` to
  `/api/validate-token` (and also sends an `X-Client-ID` header). On a `200`
  with `{"valid": true, "user": {...}, "expires_at": ...}` it returns
  `Ok(Some(CasUser))`; any non-200, `valid != true`, a `user` without `id` or
  `username`, or an unparseable body yields `Ok(None)`. A transport failure
  yields `Err(CasError::Http)`, and a redirect yields `Err(CasError::Config)`.

## The connection to One System

- **Address.** `server_url` is the address that your application uses for the validation. Use one
  that answers directly, usually the one with `https://`. The client does not follow redirects,
  because they would hand token and client secret to another server. If there is one, the sign-in
  fails, and the error names the server it leads to.
- **Two addresses.** If browsers reach One System at another address than your application, set
  `public_url` to that address. In the same Docker network, `server_url` can be
  `http://one-system-cas`. With `FORCE_HTTPS=true`, One System refuses requests over `http://`, so
  use its `https://` address then.
- **Certificates** are always checked, against a list of public certificate authorities that is
  built into the client. The trust store of the machine is not used. If your CAS server uses a
  private certificate authority, add that authority to the trust store of the machine, and this line
  to the `[dependencies]` of your application:

  ```toml
  reqwest = { version = "0.12", default-features = false, features = ["rustls-tls-native-roots"] }
  ```

## What this SDK stores

Nothing outside the memory of your process. The crate creates no session, cookie,
cache or file, and it writes no log lines.

| Where | What | How long | How to turn it off |
| --- | --- | --- | --- |
| Memory of your process | The `CasConfig`, including `client_secret` | Until you drop the `CasClient` | Not possible: every call needs it |
| Memory of your process | The SSO token and the user | During `validate_token`. After it, only the user you got back | Not possible: this is the validation itself |

What your app keeps after the login is up to you. Store the user, not the token: it
has no use after the validation. A `CasError` can contain the address of your CAS
server, so log it instead of showing it to visitors.

## Upgrading

Changes since 1.0.0:

- **Redirects are not followed.** If `server_url` redirects, for example from `http://` to
  `https://`, enter the address it leads to.
- **A reply without `id` or `username` is refused**, and so is any status other than 200.
- **`CasUser` has a new field, `is_linked`.** Code that builds a `CasUser` itself, for example in
  a test, has to set it.
- **Only `"valid": true` with a JSON object as `user` counts as a success.** Before, a
  `user` that was a JSON array was accepted too, with the array items as the fields.
- **`{:?}` no longer prints the client secret** of a `CasConfig` or `CasClient`. It
  prints `client_secret: "[hidden]"`.

## Test

```bash
cargo test
```
