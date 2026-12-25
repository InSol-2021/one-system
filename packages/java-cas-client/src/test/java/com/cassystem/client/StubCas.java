package com.cassystem.client;

import com.google.gson.Gson;
import com.sun.net.httpserver.Headers;
import com.sun.net.httpserver.HttpExchange;
import com.sun.net.httpserver.HttpServer;
import com.sun.net.httpserver.HttpsConfigurator;
import com.sun.net.httpserver.HttpsServer;

import javax.net.ssl.SSLContext;
import java.io.IOException;
import java.io.UncheckedIOException;
import java.net.InetAddress;
import java.net.InetSocketAddress;
import java.nio.charset.StandardCharsets;
import java.util.List;
import java.util.Map;
import java.util.UUID;
import java.util.concurrent.ConcurrentHashMap;
import java.util.concurrent.CopyOnWriteArrayList;

/** A stand-in CAS server for the tests: real HTTP on loopback, single-use tokens. */
final class StubCas implements AutoCloseable {
    static final String CLIENT_ID = "test-client";
    static final String CLIENT_SECRET = "test-client-secret";

    record Received(String path, Headers headers, String body) {}

    final List<Received> received = new CopyOnWriteArrayList<>();
    private final Map<String, Object> unused = new ConcurrentHashMap<>();
    private final HttpServer server;
    private int nextStatus;
    private String nextBody;
    private String nextLocation;

    StubCas() {
        this(null);
    }

    /** With a TLS context, the server speaks HTTPS. */
    StubCas(SSLContext tls) {
        InetSocketAddress address = new InetSocketAddress(InetAddress.getLoopbackAddress(), 0);
        try {
            if (tls == null) {
                server = HttpServer.create(address, 0);
            } else {
                HttpsServer https = HttpsServer.create(address, 0);
                https.setHttpsConfigurator(new HttpsConfigurator(tls));
                server = https;
            }
        } catch (IOException e) {
            throw new UncheckedIOException(e);
        }
        server.createContext("/", this::handle);
        server.start();
    }

    String url() {
        return (server instanceof HttpsServer ? "https" : "http") + "://127.0.0.1:" + server.getAddress().getPort();
    }

    /** Create an unused token for the user "asha" with these roles. */
    String issueToken(String... roles) {
        String token = "eyJ0ZXN0IjoxfQ." + UUID.randomUUID() + "." + UUID.randomUUID();
        unused.put(token, Map.of("id", 7, "username", "asha", "email", "asha@example.test", "roles", roles));
        return token;
    }

    /** Answer the next validation with this reply instead of the normal one. */
    void replyOnce(int status, String body) {
        nextStatus = status;
        nextBody = body;
    }

    /** Answer the next request with a redirect that also carries this body. */
    void redirectOnce(int status, String location, String body) {
        replyOnce(status, body);
        nextLocation = location;
    }

    Received last() {
        return received.get(received.size() - 1);
    }

    @Override
    public void close() {
        server.stop(0);
    }

    private void handle(HttpExchange exchange) throws IOException {
        String path = exchange.getRequestURI().getPath();
        String body = new String(exchange.getRequestBody().readAllBytes(), StandardCharsets.UTF_8);
        received.add(new Received(path, exchange.getRequestHeaders(), body));
        // The real server is a Laravel app and starts a session on these calls.
        exchange.getResponseHeaders().add("Set-Cookie", "laravel_session=set-by-cas; path=/; httponly");

        if (path.equals("/api/logout")) {
            send(exchange, 200, "{\"success\":true}");
        } else if (nextBody != null) {
            String reply = nextBody;
            nextBody = null;
            if (nextLocation != null) exchange.getResponseHeaders().add("Location", nextLocation);
            nextLocation = null;
            send(exchange, nextStatus, reply);
        } else {
            validate(exchange, new Gson().fromJson(body, Map.class));
        }
    }

    private void validate(HttpExchange exchange, Map<?, ?> request) throws IOException {
        boolean knownClient = CLIENT_ID.equals(request.get("client_id"))
                && CLIENT_SECRET.equals(request.get("client_secret"));
        Object user = knownClient ? unused.remove(String.valueOf(request.get("token"))) : null;
        if (user == null) {
            send(exchange, 401, "{\"error\":\"Token has already been used\"}");
        } else {
            send(exchange, 200, new Gson().toJson(Map.of("valid", true, "user", user)));
        }
    }

    private static void send(HttpExchange exchange, int status, String body) throws IOException {
        byte[] bytes = body.getBytes(StandardCharsets.UTF_8);
        exchange.sendResponseHeaders(status, bytes.length == 0 ? -1 : bytes.length);
        exchange.getResponseBody().write(bytes);
        exchange.close();
    }
}
