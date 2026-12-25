package com.cassystem.client;

import org.junit.jupiter.api.AfterEach;
import org.junit.jupiter.api.Test;
import org.junit.jupiter.params.ParameterizedTest;
import org.junit.jupiter.params.provider.ValueSource;

import javax.servlet.FilterChain;
import javax.servlet.http.HttpServletRequest;
import javax.servlet.http.HttpServletResponse;
import javax.servlet.http.HttpSession;
import java.io.PrintWriter;
import java.io.StringWriter;
import java.lang.reflect.Proxy;
import java.net.URLDecoder;
import java.util.HashMap;
import java.util.Map;
import java.util.Set;
import java.util.function.Function;

import static java.nio.charset.StandardCharsets.UTF_8;
import static org.junit.jupiter.api.Assertions.assertEquals;
import static org.junit.jupiter.api.Assertions.assertFalse;
import static org.junit.jupiter.api.Assertions.assertNotEquals;
import static org.junit.jupiter.api.Assertions.assertNull;
import static org.junit.jupiter.api.Assertions.assertTrue;

class CasAuthFilterTest {
    private final StubCas cas = new StubCas();
    private final CasClient client =
            new CasClient(new CasConfig(cas.url(), StubCas.CLIENT_ID, StubCas.CLIENT_SECRET));

    @AfterEach
    void stopServer() {
        cas.close();
    }

    @Test
    void aTokenUsedAtTheCallbackCannotBeReplayed() throws Exception {
        String token = cas.issueToken();
        assertEquals("asha", client.validateToken(token).get("username"));

        Exchange attacker = new Exchange().withSession().bearer(token);
        attacker.run(new CasAuthFilter(client));
        assertFalse(attacker.passed);
        assertEquals("/auth/login?return_url=%2Fdashboard", attacker.redirect);
        assertFalse(attacker.sessionAttributes.containsKey("cas_user"));
    }

    @Test
    void theCacheOptionAcceptsTheSameBearerTokenAgain() throws Exception {
        CasClient caching = new CasClient(
                new CasConfig(cas.url(), StubCas.CLIENT_ID, StubCas.CLIENT_SECRET).tokenCacheTtlSeconds(60));
        String token = cas.issueToken();
        for (int call = 0; call < 3; call++) {
            Exchange exchange = new Exchange().bearer(token);
            exchange.run(new CasAuthFilter(caching));
            assertTrue(exchange.passed);
        }
        assertEquals(1, cas.received.size());
    }

    @Test
    void aBearerLoginChangesTheSessionIdAndKeepsTheSession() throws Exception {
        String token = cas.issueToken();
        Exchange exchange = new Exchange().withSession().bearer(token);
        exchange.sessionAttributes.put("basket", "kept");
        String planted = exchange.sessionId;
        exchange.run(new CasAuthFilter(client));
        assertTrue(exchange.passed);
        assertNotEquals(planted, exchange.sessionId);
        assertEquals("kept", exchange.sessionAttributes.get("basket"));
        assertEquals(Set.of("basket", "cas_user"), exchange.sessionAttributes.keySet());
        assertFalse(exchange.sessionAttributes.toString().contains(token));
    }

    @Test
    void aBearerRequestWithoutASessionDoesNotStartOne() throws Exception {
        Exchange exchange = new Exchange().bearer(cas.issueToken());
        exchange.run(new CasAuthFilter(client));
        assertTrue(exchange.passed);
        assertNull(exchange.sessionId);
    }

    @Test
    void aSignedInSessionPassesWithoutAskingTheServer() throws Exception {
        Exchange exchange = new Exchange().withSession();
        exchange.sessionAttributes.put("cas_user", Map.of("username", "asha"));
        exchange.run(new CasAuthFilter(client));
        assertTrue(exchange.passed);
        assertTrue(cas.received.isEmpty());
    }

    @Test
    void theReturnUrlIsEncoded() throws Exception {
        String requested = "/dashboard/a&return_url=https://evil.example?x=%2F";
        assertEquals(requested, returnUrl(requested));
    }

    @ParameterizedTest
    @ValueSource(strings = {"//evil.example/x", "/\\evil.example", "/\t/evil.example", "https://evil.example", ""})
    void theReturnUrlStaysOnThisSite(String requested) throws Exception {
        assertEquals("/", returnUrl(requested));
    }

    private String returnUrl(String requested) throws Exception {
        Exchange exchange = new Exchange();
        exchange.uri = requested;
        exchange.run(new CasAuthFilter(client));
        String[] parts = exchange.redirect.split("[?&=]");
        assertEquals("/auth/login", parts[0]);
        assertEquals(3, parts.length, exchange.redirect);
        return URLDecoder.decode(parts[2], UTF_8);
    }

    @Test
    void jsonRequestsGet401() throws Exception {
        Exchange exchange = new Exchange();
        exchange.headers.put("Accept", "application/json");
        exchange.run(new CasAuthFilter(client));
        assertEquals(401, exchange.status);
        assertEquals("{\"error\":\"Authentication required\"}", exchange.body.toString());
    }

    @Test
    void roles() throws Exception {
        CasAuthFilter admins = new CasAuthFilter(client, "/auth/login", "admin");
        Exchange admin = new Exchange().bearer(cas.issueToken("admin"));
        admin.run(admins);
        assertTrue(admin.passed);

        Exchange other = new Exchange().bearer(cas.issueToken("reader"));
        other.run(admins);
        assertEquals(403, other.status);
    }

    /** One request through the filter, with just enough of a servlet container around it. */
    private static final class Exchange {
        final Map<String, String> headers = new HashMap<>();
        final Map<String, Object> sessionAttributes = new HashMap<>();
        final StringWriter body = new StringWriter();
        String uri = "/dashboard";
        String sessionId;
        String redirect;
        int status = 200;
        boolean passed;

        Exchange withSession() {
            sessionId = "planted-by-an-attacker";
            return this;
        }

        Exchange bearer(String token) {
            headers.put("Authorization", "Bearer " + token);
            return this;
        }

        void run(CasAuthFilter filter) throws Exception {
            HttpSession session = fake(HttpSession.class, Map.of(
                    "getAttribute", args -> sessionAttributes.get((String) args[0]),
                    "setAttribute", args -> sessionAttributes.put((String) args[0], args[1])));
            HttpServletRequest request = fake(HttpServletRequest.class, Map.of(
                    "getSession", args -> {
                        boolean create = args == null || (boolean) args[0];
                        if (sessionId == null && create) sessionId = "started";
                        return sessionId == null ? null : session;
                    },
                    "changeSessionId", args -> sessionId = "changed",
                    "getHeader", args -> headers.get((String) args[0]),
                    "getRequestURI", args -> uri,
                    "setAttribute", args -> null));
            HttpServletResponse response = fake(HttpServletResponse.class, Map.of(
                    "setStatus", args -> status = (int) args[0],
                    "setContentType", args -> null,
                    "getWriter", args -> new PrintWriter(body, true),
                    "sendRedirect", args -> redirect = (String) args[0]));
            FilterChain chain = (req, res) -> passed = true;
            filter.doFilter(request, response, chain);
        }

        private static <T> T fake(Class<T> type, Map<String, Function<Object[], Object>> methods) {
            return type.cast(Proxy.newProxyInstance(type.getClassLoader(), new Class<?>[]{type},
                    (proxy, method, args) -> {
                        Object result = methods.get(method.getName()).apply(args);
                        return method.getReturnType() == void.class ? null : result;
                    }));
        }
    }
}
