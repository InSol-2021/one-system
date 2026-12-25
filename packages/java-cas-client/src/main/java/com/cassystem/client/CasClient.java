package com.cassystem.client;

import com.google.gson.Gson;
import com.google.gson.GsonBuilder;
import com.google.gson.ToNumberPolicy;
import okhttp3.*;
import org.slf4j.Logger;
import org.slf4j.LoggerFactory;

import javax.crypto.Mac;
import javax.crypto.spec.SecretKeySpec;
import java.io.IOException;
import java.net.URLEncoder;
import java.nio.charset.StandardCharsets;
import java.util.*;
import java.util.concurrent.TimeUnit;

/**
 * CAS SSO Client for Java applications.
 *
 * <pre>
 * CasConfig config = new CasConfig("https://your-cas-server.com", "client_id", "client_secret");
 * CasClient cas = new CasClient(config);
 *
 * // Generate login URL
 * String loginUrl = cas.getLoginUrl();
 *
 * // Validate token
 * Map&lt;String, Object&gt; user = cas.validateToken(token);
 * </pre>
 */
public class CasClient {
    private static final Logger logger = LoggerFactory.getLogger(CasClient.class);
    private static final MediaType JSON = MediaType.get("application/json; charset=utf-8");
    /** Without this setting Gson reads the id 7 as 7.0, and large ids lose digits. */
    private static final Gson gson = new GsonBuilder()
            .setObjectToNumberStrategy(ToNumberPolicy.LONG_OR_DOUBLE)
            .create();

    private final CasConfig config;
    private final OkHttpClient httpClient;
    private final TokenCache tokenCache;

    public CasClient(CasConfig config) {
        this.config = config;
        this.httpClient = new OkHttpClient.Builder()
                .connectTimeout(config.getTimeoutSeconds(), TimeUnit.SECONDS)
                .readTimeout(config.getTimeoutSeconds(), TimeUnit.SECONDS)
                // A redirect would hand token and client secret to another server.
                .followRedirects(false)
                .build();
        this.tokenCache = new TokenCache(config.getTokenCacheTtlSeconds());
        if (config.isEnableSignatureValidation() && !signsRequests()) {
            logger.warn("CAS request signing is on but signatureSecret is empty: requests are sent unsigned");
        }
    }

    /**
     * Generate CAS SSO login URL.
     *
     * <p>The CAS server resolves the redirect target from the client's registered
     * callback URL, so only {@code client_id} is sent. The {@code returnUrl}
     * argument is retained for API compatibility but is not part of the request.</p>
     *
     * <p>This is the only URL the user's BROWSER is sent to, so it is built from the
     * public-facing base ({@link CasConfig#getPublicUrl()}) when one is configured,
     * falling back to {@code serverUrl} otherwise. Server-to-server calls (token
     * validation, etc.) keep using {@code serverUrl}.</p>
     */
    public String getLoginUrl(String returnUrl) {
        try {
            String publicUrl = config.getPublicUrl();
            String base = (publicUrl != null && !publicUrl.isEmpty())
                    ? publicUrl
                    : config.getServerUrl();
            return base + "/sso/login?"
                    + "client_id=" + URLEncoder.encode(config.getClientId(), "UTF-8");
        } catch (Exception e) {
            throw new RuntimeException("Failed to encode URL", e);
        }
    }

    /**
     * Generate CAS SSO login URL using the configured client.
     */
    public String getLoginUrl() {
        return getLoginUrl(null);
    }

    /**
     * Generate SSO token for a user via client credentials.
     *
     * <p>The token is returned for immediate use. The SDK does not keep it, and you
     * should not store or log it either.</p>
     *
     * @return Token data map or null
     */
    public Map<String, Object> generateSSOToken(String username) {
        try {
            long timestamp = System.currentTimeMillis() / 1000;
            Map<String, String> requestData = new LinkedHashMap<>();
            requestData.put("client_id", config.getClientId());
            requestData.put("client_secret", config.getClientSecret());
            requestData.put("username", username);

            Request.Builder builder = new Request.Builder()
                    .url(config.getServerUrl() + "/api/sso/token")
                    .post(RequestBody.create(gson.toJson(requestData), JSON))
                    .header("Content-Type", "application/json")
                    .header("X-Client-ID", config.getClientId())
                    .header("X-Timestamp", String.valueOf(timestamp));

            if (signsRequests()) {
                builder.header("X-Signature", generateSignature("POST", "/api/sso/token", requestData, timestamp));
            }

            try (Response response = httpClient.newCall(builder.build()).execute()) {
                if (response.isSuccessful() && response.body() != null) {
                    String body = response.body().string();
                    @SuppressWarnings("unchecked")
                    Map<String, Object> data = gson.fromJson(body, Map.class);
                    if (data.containsKey("token")) return data;
                }
                logger.warn("CAS SSO token generation refused: HTTP {}{}", response.code(), redirectHint(response));
            }
            return null;
        } catch (Exception e) {
            logger.error("CAS SSO token generation failed: {}", e.getClass().getSimpleName());
            return null;
        }
    }

    /**
     * Validate SSO token with CAS server.
     *
     * <p>Always asks the server and never answers from the cache. The server accepts each
     * token once, so a replayed callback URL returns null. The token has no use after this
     * call: keep the user in your session, not the token.</p>
     *
     * @return User data map or null
     */
    @SuppressWarnings("unchecked")
    public Map<String, Object> validateToken(String token) {
        try {
            long timestamp = System.currentTimeMillis() / 1000;
            Map<String, String> requestData = new LinkedHashMap<>();
            requestData.put("token", token);
            requestData.put("client_id", config.getClientId());
            requestData.put("client_secret", config.getClientSecret());

            Request.Builder builder = new Request.Builder()
                    .url(config.getServerUrl() + "/api/validate-token")
                    .post(RequestBody.create(gson.toJson(requestData), JSON))
                    .header("Content-Type", "application/json")
                    .header("X-Client-ID", config.getClientId())
                    .header("X-Timestamp", String.valueOf(timestamp));

            if (signsRequests()) {
                builder.header("X-Signature", generateSignature("POST", "/api/validate-token", requestData, timestamp));
            }

            try (Response response = httpClient.newCall(builder.build()).execute()) {
                if (response.code() == 200 && response.body() != null) {
                    String body = response.body().string();
                    Map<String, Object> data = gson.fromJson(body, Map.class);
                    // Success is exactly {"valid": true, "user": {"id": ..., "username": "...", ...}}.
                    if (data != null && Boolean.TRUE.equals(data.get("valid")) && isUser(data.get("user"))) {
                        Map<String, Object> user = (Map<String, Object>) data.get("user");
                        tokenCache.put(token, user);
                        return user;
                    }
                }
                logger.warn("CAS token validation refused: HTTP {}{}", response.code(), redirectHint(response));
            }
            return null;
        } catch (Exception e) {
            logger.error("CAS token validation failed: {}", e.getClass().getSimpleName());
            return null;
        }
    }

    /**
     * Get cached user data from token.
     *
     * <p>Returns null unless {@link CasConfig#tokenCacheTtlSeconds(int)} is set. This is for
     * the Bearer branch of {@link CasAuthFilter}. Never use it in a login callback: it answers
     * for tokens that were already used.</p>
     */
    public Map<String, Object> getUserFromToken(String token) {
        return tokenCache.get(token);
    }

    /**
     * Logout from CAS server.
     *
     * <p>The call comes from your server, not from the user's browser, so it does not end the
     * user's session at One System. End your own session first. To end the other one too, send
     * the browser to {@code {CAS URL}/auth/logout}, where the person confirms it.</p>
     *
     * @param token token to remove from the opt-in cache, or null. It is not sent to the server,
     *              and there is no need to keep a token just for this call.
     */
    public boolean logout(String token) {
        try {
            if (token != null) tokenCache.evict(token);
            Request request = new Request.Builder()
                    .url(config.getServerUrl() + "/api/logout")
                    .post(RequestBody.create("{}", JSON))
                    .build();
            try (Response response = httpClient.newCall(request).execute()) {
                return response.isSuccessful();
            }
        } catch (Exception e) {
            logger.error("CAS logout failed: {}", e.getClass().getSimpleName());
            return false;
        }
    }

    /**
     * Check if user has a specific role. One System sends no roles: the check fails unless your
     * application has added {@code roles}, a list of strings, to the user.
     */
    @SuppressWarnings("unchecked")
    public boolean userHasRole(Map<String, Object> user, String role) {
        List<String> roles = (List<String>) user.getOrDefault("roles", Collections.emptyList());
        return roles.contains(role);
    }

    /** Check if user has any of the specified roles, see {@link #userHasRole}. */
    @SuppressWarnings("unchecked")
    public boolean userHasAnyRole(Map<String, Object> user, String... roles) {
        List<String> userRoles = (List<String>) user.getOrDefault("roles", Collections.emptyList());
        for (String role : roles) {
            if (userRoles.contains(role)) return true;
        }
        return false;
    }

    /** Check if user has all specified roles, see {@link #userHasRole}. */
    @SuppressWarnings("unchecked")
    public boolean userHasAllRoles(Map<String, Object> user, String... roles) {
        List<String> userRoles = (List<String>) user.getOrDefault("roles", Collections.emptyList());
        for (String role : roles) {
            if (!userRoles.contains(role)) return false;
        }
        return true;
    }

    // --- Internal helpers ---

    private static boolean isUser(Object user) {
        return user instanceof Map<?, ?> fields
                && fields.get("id") != null && !"".equals(fields.get("id"))
                && fields.get("username") instanceof String username && !username.isEmpty();
    }

    /** Empty unless the reply is a redirect. The full address stays out of the log: it can hold the token. */
    private static String redirectHint(Response response) {
        String location = response.header("Location");
        if (!response.isRedirect() || location == null) return "";
        HttpUrl target = response.request().url().resolve(location);
        return ". It redirects to " + (target == null ? "an unknown address." : target.redact())
                + " Set serverUrl to the address that answers without a redirect";
    }

    private boolean signsRequests() {
        return config.isEnableSignatureValidation() && !config.getSignatureSecret().isEmpty();
    }

    private String generateSignature(String method, String uri, Map<String, String> data, long timestamp) {
        try {
            String body = gson.toJson(data);
            String payload = String.join("|", method, uri, body, String.valueOf(timestamp), config.getClientId());
            Mac mac = Mac.getInstance("HmacSHA256");
            mac.init(new SecretKeySpec(config.getSignatureSecret().getBytes(StandardCharsets.UTF_8), "HmacSHA256"));
            byte[] hash = mac.doFinal(payload.getBytes(StandardCharsets.UTF_8));
            return "sha256=" + bytesToHex(hash);
        } catch (Exception e) {
            throw new RuntimeException("Failed to generate signature", e);
        }
    }

    private static String bytesToHex(byte[] bytes) {
        StringBuilder sb = new StringBuilder(bytes.length * 2);
        for (byte b : bytes) sb.append(String.format("%02x", b));
        return sb.toString();
    }
}
