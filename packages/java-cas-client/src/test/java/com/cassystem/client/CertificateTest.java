package com.cassystem.client;

import org.junit.jupiter.api.AfterEach;
import org.junit.jupiter.api.BeforeEach;
import org.junit.jupiter.api.Test;
import org.junit.jupiter.api.io.TempDir;

import javax.net.ssl.KeyManagerFactory;
import javax.net.ssl.SSLContext;
import java.nio.file.Path;
import java.security.KeyStore;
import java.util.List;

import static org.junit.jupiter.api.Assertions.assertEquals;
import static org.junit.jupiter.api.Assertions.assertNull;

/** A CAS server with a certificate for 127.0.0.1 that no authority has signed. */
class CertificateTest {
    private static final String TRUST_STORE = "javax.net.ssl.trustStore";
    private static final String PASSWORD = "changeit";

    @TempDir
    private Path folder;
    private Path keyStore;
    private StubCas cas;

    @BeforeEach
    void startServer() throws Exception {
        keyStore = folder.resolve("stub.p12");
        Process keytool = new ProcessBuilder(Path.of(System.getProperty("java.home"), "bin", "keytool").toString(),
                "-genkeypair", "-alias", "stub", "-keyalg", "EC", "-dname", "CN=stub", "-ext", "san=ip:127.0.0.1",
                "-storetype", "PKCS12", "-keystore", keyStore.toString(), "-storepass", PASSWORD)
                .inheritIO().start();
        assertEquals(0, keytool.waitFor());

        KeyManagerFactory keys = KeyManagerFactory.getInstance(KeyManagerFactory.getDefaultAlgorithm());
        keys.init(KeyStore.getInstance(keyStore.toFile(), PASSWORD.toCharArray()), PASSWORD.toCharArray());
        SSLContext tls = SSLContext.getInstance("TLS");
        tls.init(keys.getKeyManagers(), null, null);
        cas = new StubCas(tls);
        RecordingLogs.LINES.clear();
    }

    @AfterEach
    void stopServer() {
        System.clearProperty(TRUST_STORE);
        System.clearProperty(TRUST_STORE + "Password");
        cas.close();
    }

    private void trustTheCertificate() {
        System.setProperty(TRUST_STORE, keyStore.toString());
        System.setProperty(TRUST_STORE + "Password", PASSWORD);
    }

    private static CasClient client(String serverUrl) {
        return new CasClient(new CasConfig(serverUrl, StubCas.CLIENT_ID, StubCas.CLIENT_SECRET).verifySsl(false));
    }

    @Test
    void anUntrustedCertificateIsRefusedEvenWithVerifySslFalse() {
        assertNull(client(cas.url()).validateToken(cas.issueToken()));
        assertEquals(List.of("ERROR CAS token validation failed: SSLHandshakeException"), RecordingLogs.LINES);
        assertEquals(List.of(), cas.received);
    }

    @Test
    void theTrustStoreOfTheJvmDecides() {
        trustTheCertificate();
        assertEquals("asha", client(cas.url()).validateToken(cas.issueToken()).get("username"));
    }

    @Test
    void aTrustedCertificateOfAnotherHostIsRefused() {
        trustTheCertificate();
        String otherHost = cas.url().replace("127.0.0.1", "localhost");
        assertNull(client(otherHost).validateToken(cas.issueToken()));
        assertEquals(List.of("ERROR CAS token validation failed: SSLPeerUnverifiedException"), RecordingLogs.LINES);
    }
}
