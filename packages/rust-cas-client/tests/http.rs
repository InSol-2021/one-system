//! The client against a small server on loopback.

use std::io::{Read, Write};
use std::net::TcpListener;
use std::sync::{Arc, Mutex};
use std::thread;

use rust_cas_client::{CasClient, CasConfig, CasError};
use rustls::pki_types::{CertificateDer, PrivateKeyDer};

const GOOD: &str =
    r#"{"valid":true,"user":{"id":7,"username":"asha","email":"asha@example.test"}}"#;

/// Gives every request the same reply and keeps the requests.
struct Server {
    url: String,
    requests: Arc<Mutex<Vec<String>>>,
}

impl Server {
    fn start(status: u16, header: &str, body: &str) -> Self {
        Self::listen("http", status, header, body, |stream| stream)
    }

    /// The certificate is signed by nobody but itself.
    #[allow(deprecated)] // `ring` has no post-quantum algorithms. This server needs none.
    fn start_tls(body: &str) -> (Self, CertificateDer<'static>) {
        let made = rcgen::generate_simple_self_signed(["127.0.0.1".to_string()]).unwrap();
        let certificate = made.cert.der().clone();
        let key = PrivateKeyDer::try_from(made.signing_key.serialize_der()).unwrap();
        let ring = Arc::new(rustls::crypto::ring::default_provider());
        let config = rustls::ServerConfig::builder_with_provider(ring)
            .with_safe_default_protocol_versions()
            .unwrap()
            .with_no_client_auth()
            .with_single_cert(vec![certificate.clone()], key)
            .unwrap();
        let config = Arc::new(config);
        let server = Self::listen("https", 200, "", body, move |stream| {
            let connection = rustls::ServerConnection::new(config.clone()).unwrap();
            rustls::StreamOwned::new(connection, stream)
        });
        (server, certificate)
    }

    fn listen<S: Read + Write>(
        scheme: &str,
        status: u16,
        header: &str,
        body: &str,
        wrap: impl Fn(std::net::TcpStream) -> S + Send + 'static,
    ) -> Self {
        let listener = TcpListener::bind("127.0.0.1:0").unwrap();
        let url = format!("{scheme}://{}", listener.local_addr().unwrap());
        let reply = format!(
            "HTTP/1.1 {status} Reply\r\n{header}Content-Length: {}\r\nConnection: close\r\n\r\n{body}",
            body.len()
        );
        let requests = Arc::new(Mutex::new(Vec::new()));
        let seen = requests.clone();
        thread::spawn(move || {
            for stream in listener.incoming().flatten() {
                let mut stream = wrap(stream);
                if let Some(request) = read_request(&mut stream) {
                    seen.lock().unwrap().push(request);
                    let _ = stream
                        .write_all(reply.as_bytes())
                        .and_then(|_| stream.flush());
                }
            }
        });
        Self { url, requests }
    }

    fn requests(&self) -> Vec<String> {
        self.requests.lock().unwrap().clone()
    }
}

fn read_request(stream: &mut impl Read) -> Option<String> {
    let mut request = Vec::new();
    let mut buffer = [0; 4096];
    loop {
        let read = stream.read(&mut buffer).ok().filter(|read| *read > 0)?;
        request.extend_from_slice(&buffer[..read]);
        let text = String::from_utf8_lossy(&request);
        let Some((head, body)) = text.split_once("\r\n\r\n") else {
            continue;
        };
        let length = head
            .to_ascii_lowercase()
            .lines()
            .find_map(|line| line.strip_prefix("content-length:")?.trim().parse().ok())
            .unwrap_or(0);
        if body.len() >= length {
            return Some(text.into_owned());
        }
    }
}

fn client(server_url: &str) -> CasClient {
    CasClient::new(CasConfig {
        server_url: server_url.into(),
        public_url: String::new(),
        client_id: "test-client".into(),
        client_secret: "test-client-secret".into(),
        callback_url: String::new(),
    })
    .unwrap()
}

#[tokio::test]
async fn the_token_is_sent_with_the_client_credentials() {
    let server = Server::start(200, "", GOOD);
    let user = client(&server.url)
        .validate_token("the-token")
        .await
        .unwrap()
        .unwrap();
    assert_eq!((user.id, user.username.as_str()), (7.into(), "asha"));

    let request = server.requests().pop().unwrap();
    assert!(
        request.starts_with("POST /api/validate-token "),
        "{request}"
    );
    let sent =
        r#"{"token":"the-token","client_id":"test-client","client_secret":"test-client-secret"}"#;
    assert!(request.ends_with(sent), "{request}");
}

#[tokio::test]
async fn only_status_200_is_a_success() {
    for status in [201, 202, 203, 206, 400, 401, 403, 500] {
        let server = Server::start(status, "", GOOD);
        let result = client(&server.url).validate_token("the-token").await;
        assert!(matches!(result, Ok(None)), "{status}: {result:?}");
    }
}

#[tokio::test]
async fn redirects_are_not_followed() {
    for status in [301, 302, 303, 307, 308] {
        let other = Server::start(200, "", GOOD);
        let location = format!(
            "Location: {}/api/validate-token?token=the-token\r\n",
            other.url
        );
        let server = Server::start(status, &location, "");

        let result = client(&server.url).validate_token("the-token").await;
        assert_eq!(other.requests(), Vec::<String>::new(), "{status}");
        let message = format!(
            "configuration error: the CAS server answered with HTTP {status} and redirects to {}. \
             Set server_url to the address that answers without a redirect",
            other.url
        );
        assert_eq!(result.unwrap_err().to_string(), message);

        assert!(!client(&server.url).logout().await.unwrap());
        assert_eq!(other.requests(), Vec::<String>::new(), "{status}");
    }
}

#[tokio::test]
async fn the_message_about_a_redirect_names_only_scheme_and_host() {
    let server = Server::start(
        302,
        "Location: //user:secret@other.example:81/x?token=secret\r\n",
        "",
    );
    let message = client(&server.url)
        .validate_token("the-token")
        .await
        .unwrap_err()
        .to_string();
    assert!(
        message.contains("redirects to http://other.example:81. "),
        "{message}"
    );
    assert!(!message.contains("secret"), "{message}");
}

#[tokio::test]
async fn a_redirect_without_a_target_is_a_refusal() {
    let server = Server::start(302, "", GOOD);
    let result = client(&server.url).validate_token("the-token").await;
    assert!(matches!(result, Ok(None)), "{result:?}");
}

#[tokio::test]
async fn an_unknown_certificate_is_refused() {
    let (server, certificate) = Server::start_tls(GOOD);
    let result = client(&server.url).validate_token("the-token").await;
    assert!(matches!(result, Err(CasError::Http(_))), "{result:?}");
    assert_eq!(server.requests(), Vec::<String>::new());

    // The server itself works: a client that trusts the certificate gets the reply.
    let trusting = reqwest::Client::builder()
        .add_root_certificate(reqwest::Certificate::from_der(&certificate).unwrap())
        .build()
        .unwrap();
    assert_eq!(
        trusting.get(&server.url).send().await.unwrap().status(),
        200
    );
}
