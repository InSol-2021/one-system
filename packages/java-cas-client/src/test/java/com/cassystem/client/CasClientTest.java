package com.cassystem.client;

import org.junit.jupiter.api.AfterEach;
import org.junit.jupiter.api.BeforeEach;
import org.junit.jupiter.api.Test;
import org.junit.jupiter.params.ParameterizedTest;
import org.junit.jupiter.params.provider.NullAndEmptySource;
import org.junit.jupiter.params.provider.ValueSource;

import javax.crypto.Mac;
import javax.crypto.spec.SecretKeySpec;
import java.util.HexFormat;
import java.util.List;
import java.util.Map;

import static java.nio.charset.StandardCharsets.UTF_8;
import static org.junit.jupiter.api.Assertions.assertEquals;
import static org.junit.jupiter.api.Assertions.assertFalse;
import static org.junit.jupiter.api.Assertions.assertNull;

class CasClientTest {
    private static final String USER = "{\"id\":7,\"username\":\"asha\"}";
    private static final String GOOD = "{\"valid\":true,\"user\":" + USER + "}";

    private final StubCas cas = new StubCas();

    @BeforeEach
    void forgetLogs() {
        RecordingLogs.LINES.clear();
    }

    @AfterEach
    void stopServer() {
        cas.close();
    }

    private CasConfig config() {
        return new CasConfig(cas.url(), StubCas.CLIENT_ID, StubCas.CLIENT_SECRET);
    }

    private Map<String, Object> validateReply(int status, String body) {
        cas.replyOnce(status, body);
        return new CasClient(config()).validateToken("the-token");
    }

    @Test
    void aFreshTokenReturnsItsUser() {
        assertEquals("asha", new CasClient(config()).validateToken(cas.issueToken()).get("username"));
    }

    @Test
    void aUsedTokenIsRefused() {
        CasClient client = new CasClient(config());
        String token = cas.issueToken();
        client.validateToken(token);
        assertNull(client.validateToken(token));
        assertEquals(2, cas.received.size());
    }

    @ParameterizedTest
    @ValueSource(strings = {"\"true\"", "\"yes\"", "1", "[true]", "{\"ok\":true}", "false", "0", "\"\"", "null"})
    void onlyTheBooleanTrueCountsAsValid(String valid) {
        assertNull(validateReply(200, "{\"valid\":" + valid + ",\"user\":" + USER + "}"));
    }

    @Test
    void aMissingValidFieldIsAFailure() {
        assertNull(validateReply(200, "{\"user\":" + USER + "}"));
    }

    @ParameterizedTest
    @ValueSource(strings = {"null", "\"admin\"", "1", "[]", "[\"admin\"]"})
    void theUserMustBeAnObject(String user) {
        assertNull(validateReply(200, "{\"valid\":true,\"user\":" + user + "}"));
        assertNull(validateReply(200, "{\"valid\":true}"));
    }

    @ParameterizedTest
    @ValueSource(strings = {
            "{}", "{\"id\":7}", "{\"username\":\"asha\"}",
            "{\"id\":null,\"username\":null}", "{\"id\":null,\"username\":\"asha\"}", "{\"id\":\"\",\"username\":\"asha\"}",
            "{\"id\":7,\"username\":null}", "{\"id\":7,\"username\":\"\"}", "{\"id\":7,\"username\":5}"})
    void theUserNeedsAnIdAndAName(String user) {
        cas.replyOnce(200, "{\"valid\":true,\"user\":" + user + "}");
        CasClient client = new CasClient(config().tokenCacheTtlSeconds(60));
        assertNull(client.validateToken("the-token"));
        assertNull(client.getUserFromToken("the-token"));
    }

    @Test
    void numbersKeepTheirValue() {
        String body = "{\"valid\":true,\"user\":{\"id\":9007199254740993,\"username\":\"asha\",\"score\":1.5}}";
        Map<String, Object> user = validateReply(200, body);
        assertEquals(9007199254740993L, user.get("id"));
        assertEquals(1.5, user.get("score"));
    }

    @ParameterizedTest
    @ValueSource(ints = {201, 202, 203, 206})
    void onlyStatus200IsASuccess(int status) {
        assertNull(validateReply(status, GOOD));
    }

    @ParameterizedTest
    @ValueSource(ints = {301, 302, 303, 307, 308})
    void redirectsAreNotFollowed(int status) {
        try (StubCas other = new StubCas()) {
            CasClient client = new CasClient(config());
            String location = other.url() + "/moved?token=the-token";
            String hint = "HTTP " + status + ". It redirects to " + other.url() + "/... "
                    + "Set serverUrl to the address that answers without a redirect";

            cas.redirectOnce(status, location, GOOD);
            other.replyOnce(200, GOOD);
            assertNull(client.validateToken("the-token"));

            cas.redirectOnce(status, location, "{\"token\":\"t\"}");
            other.replyOnce(200, "{\"token\":\"t\"}");
            assertNull(client.generateSSOToken("asha"));

            assertEquals(List.of(), other.received);
            assertEquals(List.of(
                    "WARN CAS token validation refused: " + hint,
                    "WARN CAS SSO token generation refused: " + hint), RecordingLogs.LINES);
        }
    }

    @Test
    void errorsAndMalformedRepliesAreFailures() {
        assertNull(validateReply(401, GOOD));
        assertNull(validateReply(500, GOOD));
        for (String body : List.of("not json", "[true]", "true", "null", "", "{\"valid\":true,")) {
            assertNull(validateReply(200, body), body);
        }
    }

    @Test
    void nothingIsKeptAfterValidation() {
        CasClient client = new CasClient(config());
        String token = cas.issueToken();
        client.validateToken(token);
        assertNull(client.getUserFromToken(token));
    }

    @Test
    void theCacheOptionKeepsTheUserForTheFilterOnly() {
        CasClient client = new CasClient(config().tokenCacheTtlSeconds(60));
        String token = cas.issueToken();
        client.validateToken(token);
        assertEquals("asha", client.getUserFromToken(token).get("username"));
        assertNull(client.validateToken(token));

        client.validateToken("unknown");
        assertNull(client.getUserFromToken("unknown"));

        client.logout(token);
        assertNull(client.getUserFromToken(token));
    }

    @Test
    void cookiesSetByTheCasServerAreNotSentBack() {
        CasClient client = new CasClient(config());
        client.validateToken(cas.issueToken());
        client.validateToken(cas.issueToken());
        assertFalse(cas.last().headers().containsKey("Cookie"));
    }

    @ParameterizedTest
    @NullAndEmptySource
    void noSignatureIsSentWithoutASecret(String secret) {
        new CasClient(config().enableSignatureValidation(true)).validateToken(cas.issueToken());
        assertFalse(cas.last().headers().containsKey("X-Signature"));

        CasConfig emptied = config().enableSignatureValidation(true).signatureSecret(secret);
        assertEquals("asha", new CasClient(emptied).validateToken(cas.issueToken()).get("username"));
        assertFalse(cas.last().headers().containsKey("X-Signature"));
    }

    @Test
    void theConfiguredSecretSignsTheRequest() throws Exception {
        new CasClient(config().enableSignatureValidation(true).signatureSecret("s3cret"))
                .validateToken(cas.issueToken());
        StubCas.Received sent = cas.last();
        String payload = String.join("|", "POST", "/api/validate-token", sent.body(),
                sent.headers().getFirst("X-Timestamp"), StubCas.CLIENT_ID);
        Mac mac = Mac.getInstance("HmacSHA256");
        mac.init(new SecretKeySpec("s3cret".getBytes(UTF_8), "HmacSHA256"));
        String expected = "sha256=" + HexFormat.of().formatHex(mac.doFinal(payload.getBytes(UTF_8)));
        assertEquals(expected, sent.headers().getFirst("X-Signature"));
    }

    @Test
    void aRefusalLogsTheStatusOnly() {
        validateReply(401, "{\"error\":\"refused\",\"user\":" + USER + "}");
        assertEquals(List.of("WARN CAS token validation refused: HTTP 401"), RecordingLogs.LINES);
    }

    @Test
    void anExceptionLogsItsClassOnly() {
        CasClient client = new CasClient(config());
        cas.close();
        client.validateToken("the-token");
        client.logout("the-token");
        client.generateSSOToken("asha");
        assertEquals(List.of(
                "ERROR CAS token validation failed: ConnectException",
                "ERROR CAS logout failed: ConnectException",
                "ERROR CAS SSO token generation failed: ConnectException"), RecordingLogs.LINES);
    }

    @Test
    void theLoginUrlSendsOnlyTheClientIdAndPrefersThePublicHost() {
        CasClient client = new CasClient(config().publicUrl("https://sso.example.test/"));
        assertEquals("https://sso.example.test/sso/login?client_id=test-client", client.getLoginUrl("/ignored"));
    }
}
