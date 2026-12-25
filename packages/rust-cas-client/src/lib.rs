//! # rust-cas-client
//!
//! A small, framework-agnostic client for the **One System CAS** SSO protocol.
//!
//! It does exactly two things, mirroring the other language SDKs in this repo:
//!
//! 1. [`CasClient::login_url`] — builds the browser redirect
//!    `{CAS_BASE}/sso/login?client_id=ID`. The CAS server authenticates the
//!    user and 302-redirects back to the client's *registered* callback URL with
//!    `?token=<JWT>` appended.
//! 2. [`CasClient::validate_token`] — validates that single-use token
//!    **server-to-server** by POSTing `{token, client_id, client_secret}` to
//!    `{CAS_BASE}/api/validate-token`. On success the CAS server returns
//!    `{ "valid": true, "user": { id, username, email }, "expires_at": ... }`.
//!
//! The `client_secret` is only ever used here (server-side) and is never exposed
//! to the browser. The JWT is single-use, so callers must validate it exactly
//! once and then establish their own application session.
//!
//! The crate is deliberately runtime/framework agnostic: it exposes one async
//! method backed by `reqwest` and plain data types, so it drops into axum,
//! actix-web, or any other stack.

use std::fmt;

use serde::{Deserialize, Serialize};
use thiserror::Error;
use url::Url;

/// Errors that can occur while talking to the CAS server.
#[derive(Debug, Error)]
pub enum CasError {
    /// A required configuration field was empty, or `server_url` redirects to another address.
    #[error("configuration error: {0}")]
    Config(String),

    /// The underlying HTTP request failed (DNS, connection, timeout, ...).
    #[error("http transport error: {0}")]
    Http(#[from] reqwest::Error),

    /// The base URL could not be parsed/joined.
    #[error("invalid url: {0}")]
    Url(#[from] url::ParseError),
}

/// The authenticated user returned by the CAS server on successful validation.
///
/// Mirrors the shape returned by the other SDKs: `{ id, username, email }`, and
/// `is_linked` for a linked account.
#[derive(Debug, Clone, Serialize, Deserialize)]
pub struct CasUser {
    /// Identifier of the person at the CAS server. It never changes. Never null or empty.
    #[serde(default)]
    pub id: serde_json::Value,
    /// Login name, never empty. For a linked account it is the name in your application.
    #[serde(default)]
    pub username: String,
    /// Email address. For a linked account it is the same name as in `username`, so it is
    /// not always an address.
    #[serde(default)]
    pub email: String,
    /// The person connected their CAS account with an account in your application. Look for
    /// an account of your own by name only if this is true.
    #[serde(default)]
    pub is_linked: bool,
    /// The CAS server sends no roles, so this is empty. Your application can fill it before
    /// it stores the user in its session.
    #[serde(default)]
    pub roles: Vec<String>,
}

/// Wire shape of the POST body sent to `/api/validate-token`.
#[derive(Serialize)]
struct ValidateRequest<'a> {
    token: &'a str,
    client_id: &'a str,
    client_secret: &'a str,
}

/// Configuration for a [`CasClient`].
///
/// The crate reads no environment variables: your application fills in the values.
/// `server_url` is the address used for the **server-side** validation call; the
/// callback URL is browser-facing and registered with the CAS server.
#[derive(Clone)]
pub struct CasConfig {
    /// CAS server origin used for server-to-server calls, e.g.
    /// `https://sso.example.com` (no trailing slash required — it is normalized).
    /// Use the address that answers directly: redirects are not followed.
    pub server_url: String,
    /// Optional PUBLIC, browser-facing CAS origin used to build the
    /// `/sso/login` redirect, e.g. `https://sso.example.com`. In a
    /// split-horizon deployment the browser cannot reach `server_url` (an
    /// internal docker host), so the login redirect must target this public
    /// origin instead. When empty, [`login_url`](CasClient::login_url) falls
    /// back to `server_url` (single-url local dev). Validation always uses
    /// `server_url`.
    pub public_url: String,
    /// Registered client id for this app, e.g. `rust-sample`.
    pub client_id: String,
    /// Registered client secret (server-side only — never sent to the browser).
    pub client_secret: String,
    /// Browser-facing callback URL registered with the CAS server. It is for your own
    /// use: the CAS server takes the one you registered.
    pub callback_url: String,
}

/// Leaves out the value of `client_secret`, so that a logged config does not leak it.
impl fmt::Debug for CasConfig {
    fn fmt(&self, f: &mut fmt::Formatter<'_>) -> fmt::Result {
        f.debug_struct("CasConfig")
            .field("server_url", &self.server_url)
            .field("public_url", &self.public_url)
            .field("client_id", &self.client_id)
            .field("client_secret", &"[hidden]")
            .field("callback_url", &self.callback_url)
            .finish()
    }
}

/// The CAS SSO client.
#[derive(Debug, Clone)]
pub struct CasClient {
    config: CasConfig,
    http: reqwest::Client,
    /// Normalized internal base for server-to-server calls (trailing slash
    /// stripped).
    base: String,
    /// Normalized PUBLIC base for the browser `/sso/login` redirect. Falls back
    /// to `base` when no `public_url` is configured.
    public_base: String,
}

impl CasClient {
    /// Build a client from [`CasConfig`].
    ///
    /// Returns [`CasError::Config`] if `server_url`, `client_id`, or
    /// `client_secret` are empty.
    pub fn new(config: CasConfig) -> Result<Self, CasError> {
        if config.server_url.trim().is_empty() {
            return Err(CasError::Config("server_url is required".into()));
        }
        if config.client_id.trim().is_empty() {
            return Err(CasError::Config("client_id is required".into()));
        }
        if config.client_secret.trim().is_empty() {
            return Err(CasError::Config("client_secret is required".into()));
        }

        let base = config.server_url.trim_end_matches('/').to_string();
        // The browser login redirect prefers the public origin; fall back to the
        // internal base when no public_url is configured (single-url local dev).
        let public_base = if config.public_url.trim().is_empty() {
            base.clone()
        } else {
            config.public_url.trim_end_matches('/').to_string()
        };
        // A redirect would hand token and client secret to another server.
        let http = reqwest::Client::builder()
            .timeout(std::time::Duration::from_secs(30))
            .redirect(reqwest::redirect::Policy::none())
            .build()?;

        Ok(Self {
            config,
            http,
            base,
            public_base,
        })
    }

    /// Accessor for the configured client id (handy for templates/logging).
    pub fn client_id(&self) -> &str {
        &self.config.client_id
    }

    /// Accessor for the configured callback URL.
    pub fn callback_url(&self) -> &str {
        &self.config.callback_url
    }

    /// Build the CAS SSO login URL: `{CAS_PUBLIC_BASE}/sso/login?client_id=ID`.
    ///
    /// This is a BROWSER redirect, so it is built from the public-facing base
    /// (`public_url` when set, otherwise `server_url`) — never the internal
    /// back-channel host, which the browser cannot reach in a split-horizon
    /// deployment.
    ///
    /// Per the protocol, only `client_id` is sent — the CAS server looks up the
    /// client's registered callback URL and appends the token to it.
    pub fn login_url(&self) -> Result<String, CasError> {
        let mut u = Url::parse(&format!("{}/sso/login", self.public_base))?;
        u.query_pairs_mut()
            .append_pair("client_id", &self.config.client_id);
        Ok(u.to_string())
    }

    /// Validate a single-use CAS token **server-to-server**.
    ///
    /// POSTs `{token, client_id, client_secret}` to
    /// `{CAS_BASE}/api/validate-token`. On a `200` response with
    /// `{"valid": true, "user": {...}}` the parsed [`CasUser`] is returned.
    /// Any non-200 status, `valid != true`, or a user without id or username
    /// yields `Ok(None)`. Transport-level failures return [`CasError::Http`]. A
    /// redirect is not followed and returns [`CasError::Config`].
    ///
    /// The token is single-use: call this exactly once per callback, then store
    /// the returned user in the app's own session.
    pub async fn validate_token(&self, token: &str) -> Result<Option<CasUser>, CasError> {
        let body = ValidateRequest {
            token,
            client_id: &self.config.client_id,
            client_secret: &self.config.client_secret,
        };

        let resp = self
            .http
            .post(format!("{}/api/validate-token", self.base))
            .header("X-Client-ID", &self.config.client_id)
            .json(&body)
            .send()
            .await?;

        if let Some(target) = redirect_target(&resp) {
            return Err(CasError::Config(format!(
                "the CAS server answered with HTTP {} and redirects to {target}. \
                 Set server_url to the address that answers without a redirect",
                resp.status().as_u16()
            )));
        }
        if resp.status() != reqwest::StatusCode::OK {
            return Ok(None);
        }

        match resp.bytes().await {
            Ok(body) => Ok(parse_user(&body)),
            Err(_) => Ok(None),
        }
    }

    /// Call `POST /api/logout` at the CAS server.
    ///
    /// The call comes from your server, not from the user's browser, so it does not end
    /// the user's session there. End your own session first. To end the other one too, send
    /// the browser to `{CAS URL}/auth/logout`, where the person confirms it. Errors are
    /// swallowed into `Ok(false)`.
    pub async fn logout(&self) -> Result<bool, CasError> {
        match self
            .http
            .post(format!("{}/api/logout", self.base))
            .send()
            .await
        {
            Ok(resp) => Ok(resp.status().is_success()),
            Err(_) => Ok(false),
        }
    }
}

/// Scheme and host of a redirect. The full address stays out: it can hold the token.
fn redirect_target(resp: &reqwest::Response) -> Option<String> {
    if !resp.status().is_redirection() {
        return None;
    }
    let location = resp
        .headers()
        .get(reqwest::header::LOCATION)?
        .to_str()
        .ok()?;
    let target = resp.url().join(location).ok()?;
    Some(target.origin().ascii_serialization())
}

/// The user of a `/api/validate-token` reply, if it is exactly
/// `{"valid": true, "user": {"id": ..., "username": "...", ...}}`.
fn parse_user(body: &[u8]) -> Option<CasUser> {
    let reply: serde_json::Value = serde_json::from_slice(body).ok()?;
    // serde would also build a `CasUser` from a JSON array, even an empty one.
    let user = reply.get("user").filter(|user| user.is_object())?;
    if *reply.get("valid")? != true {
        return None;
    }
    let user = CasUser::deserialize(user).ok()?;
    let complete = !user.id.is_null() && user.id != "" && !user.username.is_empty();
    complete.then_some(user)
}

#[cfg(test)]
mod tests {
    use super::*;

    fn client() -> CasClient {
        CasClient::new(CasConfig {
            server_url: "http://one-system-cas/".into(),
            public_url: "".into(),
            client_id: "rust-sample".into(),
            client_secret: "secret".into(),
            callback_url: "http://localhost:9111/cas/callback".into(),
        })
        .unwrap()
    }

    #[test]
    fn login_url_has_client_id_and_strips_trailing_slash() {
        // No public_url configured -> falls back to the server_url base.
        let url = client().login_url().unwrap();
        assert_eq!(url, "http://one-system-cas/sso/login?client_id=rust-sample");
    }

    #[test]
    fn login_url_prefers_public_url_when_set() {
        let c = CasClient::new(CasConfig {
            server_url: "http://one-system-cas".into(),
            public_url: "https://sso.example.com/".into(),
            client_id: "rust-sample".into(),
            client_secret: "secret".into(),
            callback_url: "http://localhost:9111/cas/callback".into(),
        })
        .unwrap();
        // Browser redirect uses the PUBLIC base (trailing slash stripped)...
        assert_eq!(
            c.login_url().unwrap(),
            "https://sso.example.com/sso/login?client_id=rust-sample"
        );
        // ...while server-to-server calls keep using the internal base.
        assert_eq!(c.base, "http://one-system-cas");
    }

    #[test]
    fn a_valid_reply_returns_the_user() {
        let body = br#"{"valid":true,"user":{"id":7,"username":"asha","email":"asha@example.test"},
            "expires_at":"2099-01-01 00:00:00"}"#;
        let user = parse_user(body).unwrap();
        assert_eq!((user.id, user.username.as_str()), (7.into(), "asha"));
        assert!(!user.is_linked);
    }

    #[test]
    fn a_linked_account_is_marked() {
        let body = br#"{"valid":true,"user":{"id":7,"username":"a.shah","email":"a.shah","is_linked":true}}"#;
        assert!(parse_user(body).unwrap().is_linked);
    }

    #[test]
    fn the_user_needs_an_id_and_a_name() {
        let accepted: Vec<&str> = [
            r#"{"username":"asha"}"#,
            r#"{"id":null,"username":"asha"}"#,
            r#"{"id":"","username":"asha"}"#,
            r#"{"id":7}"#,
            r#"{"id":7,"username":null}"#,
            r#"{"id":7,"username":""}"#,
            r#"{"id":7,"username":7}"#,
        ]
        .into_iter()
        .filter(|user| {
            parse_user(format!(r#"{{"valid":true,"user":{user}}}"#).as_bytes()).is_some()
        })
        .collect();
        assert_eq!(accepted, Vec::<&str>::new());
    }

    #[test]
    fn only_valid_true_with_a_user_object_is_a_success() {
        let accepted: Vec<&str> = [
            r#"{"user":{"id":7,"username":"asha"}}"#,
            r#"{"valid":false,"user":{"id":7,"username":"asha"}}"#,
            r#"{"valid":"true","user":{"id":7,"username":"asha"}}"#,
            r#"{"valid":1,"user":{"id":7,"username":"asha"}}"#,
            r#"{"valid":null,"user":{"id":7,"username":"asha"}}"#,
            r#"{"valid":true}"#,
            r#"{"valid":true,"user":null}"#,
            r#"{"valid":true,"user":"asha"}"#,
            r#"{"valid":true,"user":[]}"#,
            r#"{"valid":true,"user":[7,"asha"]}"#,
            r#"[true,{"id":7,"username":"asha"}]"#,
            "not json",
            "",
        ]
        .into_iter()
        .filter(|body| parse_user(body.as_bytes()).is_some())
        .collect();
        assert_eq!(accepted, Vec::<&str>::new());
    }

    #[test]
    fn debug_output_hides_the_client_secret() {
        let mut config = client().config;
        config.client_secret = "do-not-print-me".into();
        let output = format!("{:?} {:?}", config.clone(), CasClient::new(config));
        assert!(output.contains("rust-sample"));
        assert!(!output.contains("do-not-print-me"), "{output}");
    }

    #[test]
    fn empty_config_is_rejected() {
        let err = CasClient::new(CasConfig {
            server_url: "".into(),
            public_url: "".into(),
            client_id: "x".into(),
            client_secret: "y".into(),
            callback_url: "z".into(),
        });
        assert!(err.is_err());
    }
}
