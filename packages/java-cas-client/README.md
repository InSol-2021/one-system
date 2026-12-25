# Java CAS Client

A Java library for seamless integration with One System CAS (Central Authentication Service) SSO servers. Works with Spring Boot, Java EE / Jakarta EE 8 servlet containers, and any Java framework on the `javax.servlet` API.

## Features

- 🔐 **Single sign-on**: your server checks the token of each sign-in with One System
- 👥 **Servlet filter**: protects pages, and checks roles that your application gives to its users
- ☕ **Spring Boot 2.7.x**: register the filter as a bean
- 🔄 **Optional token cache**: in memory, thread-safe and off by default; see [What this SDK stores](#what-this-sdk-stores)
- 📦 **Java 17**: uses OkHttp, Gson and SLF4J

## Installation

### Maven

```xml
<dependency>
    <groupId>io.github.insol-dev</groupId>
    <artifactId>cas-client</artifactId>
    <version>2.0.0</version>
</dependency>
```

### Gradle

```groovy
implementation 'io.github.insol-dev:cas-client:2.0.0'
```

## Requirements

- **Java 17+** (the package compiles to Java 17 bytecode).
- Built against the **`javax.servlet`** API (servlet-api 4.0.1). With Spring Boot, use **2.7.x** — Spring Boot 3 switched to `jakarta.servlet` and is **not** binary-compatible with `CasAuthFilter`.
- Pulls in OkHttp 4.12, Gson 2.10, and SLF4J 2.0.

## Quick Start

### 1. Initialize the Client

```java
import com.cassystem.client.CasClient;
import com.cassystem.client.CasConfig;

CasConfig config = new CasConfig(
    "https://your-cas-server.com",
    "your_client_id",
    "your_client_secret"
).callbackUrl("https://your-app.com/cas/callback");

CasClient cas = new CasClient(config);
```

### 2. Protect pages (Spring Boot)

```java
import com.cassystem.client.*;
import org.springframework.boot.web.servlet.FilterRegistrationBean;
import org.springframework.context.annotation.*;

@Configuration
public class CasConfiguration {

    @Bean
    public CasClient casClient() {
        CasConfig config = new CasConfig(
            System.getenv("CAS_SERVER_URL"),
            System.getenv("CAS_CLIENT_ID"),
            System.getenv("CAS_CLIENT_SECRET")
        );
        return new CasClient(config);
    }

    @Bean
    public FilterRegistrationBean<CasAuthFilter> casAuthFilter(CasClient casClient) {
        FilterRegistrationBean<CasAuthFilter> reg = new FilterRegistrationBean<>();
        reg.setFilter(new CasAuthFilter(casClient));
        reg.setName("casAuthFilter");
        reg.addUrlPatterns("/dashboard/*", "/profile/*");
        reg.setOrder(1);
        return reg;
    }

    // Only for users with the role "admin". Step 3 shows where the role comes from.
    @Bean
    public FilterRegistrationBean<CasAuthFilter> casAdminFilter(CasClient casClient) {
        FilterRegistrationBean<CasAuthFilter> reg = new FilterRegistrationBean<>();
        reg.setFilter(new CasAuthFilter(casClient, "/auth/login", "admin"));
        reg.setName("casAdminFilter");
        reg.addUrlPatterns("/admin/*");
        reg.setOrder(2);
        return reg;
    }
}
```

Give each filter its own name. Spring Boot registers only the first of several filters with the
same name, and the pages of the others are then open to everybody.

### 3. Sign in and sign out

```java
import com.cassystem.client.CasClient;
import org.springframework.http.HttpStatus;
import org.springframework.stereotype.Controller;
import org.springframework.web.bind.annotation.*;
import org.springframework.web.server.ResponseStatusException;

import javax.servlet.http.HttpServletRequest;
import javax.servlet.http.HttpSession;
import java.util.List;
import java.util.Map;
import java.util.Set;

@Controller
public class CasController {

    // The One System ids of your administrators. Read them from your own database.
    private static final Set<Long> ADMINISTRATORS = Set.of(7L, 12L);

    private final CasClient casClient;

    public CasController(CasClient casClient) {
        this.casClient = casClient;
    }

    @GetMapping("/auth/login")
    public String login() {
        return "redirect:" + casClient.getLoginUrl();
    }

    // The callback address that you registered at One System
    @GetMapping("/cas/callback")
    public String callback(@RequestParam("token") String token, HttpServletRequest request) {
        // A token works once: store the user, not the token.
        Map<String, Object> user = casClient.validateToken(token);
        if (user == null) {
            throw new ResponseStatusException(HttpStatus.UNAUTHORIZED, "Sign-in failed");
        }
        if (ADMINISTRATORS.contains(user.get("id"))) {
            user.put("roles", List.of("admin"));
        }

        HttpSession session = request.getSession();
        request.changeSessionId(); // an id from before the sign-in must not work after it
        session.setAttribute("cas_user", user);
        return "redirect:/dashboard";
    }

    @PostMapping("/auth/logout")
    public String logout(HttpServletRequest request) {
        HttpSession session = request.getSession(false);
        if (session != null) {
            session.invalidate();
        }
        return "redirect:/";
    }
}
```

**Roles.** One System does not send roles. Role checks refuse everybody unless your application
adds a role to the user itself. The callback above does that for people who sign in with the
browser. A user who signs in with a Bearer token gets no role, so a filter that asks for a role
answers `403`. Protect such addresses with a filter without a role, and check the user in your own
code: the filter puts it on the request as the attribute `cas_user`.

**Linked accounts.** People can connect their One System account with an account they already have
in your application. One System then sends the name of that account in both `username` and
`email`, together with `is_linked: true`. So `email` is not always an address. Look for an existing
account of your own by name only if `is_linked` is `true`; otherwise recognise people by `id`,
which never changes.

**The requested page.** One System always returns to the callback address that you registered.
`CasAuthFilter` adds the path that somebody asked for to your login address, as `return_url`. To
go back there, keep it in the session when `/auth/login` is called, and use it at the end of the
callback. Accept only a path that starts with `/` and a letter or digit, because anybody can write
another address there.

**Signing out** of your application does not end the session at One System. To end that too, send
the browser to `{CAS URL}/auth/logout`, where the person confirms it.

### 4. Other calls

```java
// Create a token for a user (server to server)
Map<String, Object> tokenData = casClient.generateSSOToken("john_doe");

// Check the roles that your application has added to the user
boolean isAdmin = casClient.userHasRole(user, "admin");
boolean isStaff = casClient.userHasAnyRole(user, "admin", "manager");
boolean isBoth = casClient.userHasAllRoles(user, "admin", "manager");
```

## API Reference

| Method | Description |
|--------|-------------|
| `getLoginUrl()` | The address that starts a sign-in. `getLoginUrl(returnUrl)` gives the same: the argument is not sent |
| `generateSSOToken(username)` | Generate SSO token |
| `validateToken(token)` | Validate the token with the server. Returns the user as a Map with at least `id` and `username`, or `null`. Never answers from the cache |
| `getUserFromToken(token)` | Get cached user data; `null` unless `tokenCacheTtlSeconds` is set. Never use it in a login callback |
| `logout(token)` | Remove `token` from the cache unless it is `null`, and call `POST /api/logout`. The call comes from your server, so it does not end the session in the browser |
| `userHasRole(user, role)` | Does the user have this role? The roles come from your application |
| `userHasAnyRole(user, roles...)` | Does the user have one of these roles? |
| `userHasAllRoles(user, roles...)` | Does the user have all of these roles? |

## CAS endpoints

The client talks to these One System CAS endpoints (relative to the configured server URL):

| Call | Endpoint | Request | Response |
|------|----------|---------|----------|
| `getLoginUrl()` | `GET /sso/login?client_id=...` | browser redirect | CAS redirects back to the registered `callback_url` with `?token=<JWT>` |
| `validateToken(token)` | `POST /api/validate-token` | `{ token, client_id, client_secret }` | `{ valid: true, user: { id, username, email }, expires_at }`, for a linked account also `is_linked: true` in `user`. The token works **once** |
| `generateSSOToken(username)` | `POST /api/sso/token` | `{ client_id, client_secret, username }` | `{ redirect_url, token }` |
| `logout(token)` | `POST /api/logout` | — | notifies the server; the token is not sent |

## The connection to One System

- **Address.** Use the address that answers directly, usually the one with `https://`. The client
  does not follow redirects, because they would hand token and client secret to another server.
  If there is one, the sign-in fails, and the log names the server it leads to.
- **Certificates** are always verified. `CasConfig.verifySsl(false)` has never had an effect and
  still has none; it stays so that existing code compiles. If your CAS server uses a private
  certificate authority, add that authority to the trust store of your JVM.
- **Signature.** `enableSignatureValidation` and `signatureSecret` add an `X-Signature` header to
  the requests. One System ignores it.

## What this SDK stores

The SSO token is never stored or logged. Log lines hold an HTTP status or an error class.

| Where | What | How long | How to turn it off |
|-------|------|----------|--------------------|
| Your `HttpSession`, attribute `cas_user` | The user as sent by the server: id, username, email | Until the session ends | `CasAuthFilter` writes it only when a request that already has a session signs in with `Authorization: Bearer`. What your own callback stores is up to you |
| Memory of your JVM | Nothing by default. With `tokenCacheTtlSeconds`: the user, under the SHA-256 of the token, for at most 10,000 tokens | `tokenCacheTtlSeconds`, or until `logout(token)`. Expired entries are deleted when the cache is next used | Leave `tokenCacheTtlSeconds` at 0 |

### The token cache

Set `tokenCacheTtlSeconds` only if your API clients send the same SSO token as
`Authorization: Bearer` on every call and have no session:

```java
CasConfig config = new CasConfig(serverUrl, clientId, clientSecret)
    .tokenCacheTtlSeconds(600);
```

`CasAuthFilter` then accepts a token again for that long after it was validated. The risk:
tokens arrive in your callback URL, so they are in browser histories and access logs, and
during that time a copy signs its holder in. Choose a short time. Each `CasClient` has its
own cache, so share one instance between your filters.

## Upgrading

Changes since 2.0.0:

- **Check your Spring Boot configuration.** Earlier versions of this page registered two filters
  without a name. Spring Boot then uses only the first, and `/admin/*` is open to everybody. Add
  `setName`, as shown [above](#2-protect-pages-spring-boot).
- **The role `admin` comes from your application.** One System has never sent roles, so an active
  filter with a role refuses everybody until your callback adds the role, as shown
  [above](#3-sign-in-and-sign-out).
- **`id` is a whole number**, a `Long`. It was a `Double`, so `7` arrived as `7.0`. If your code
  casts it to `Double`, or if you stored `7.0` as text, change that. `((Number) id).longValue()`
  works with both. This needs Gson 2.8.9 or newer.
- **Redirects are not followed.** If `serverUrl` redirects, for example from `http://` to
  `https://`, enter the address it leads to.
- **A reply without `id` or `username` is refused**, and so is any status other than 200.
- **The token cache is off by default.** Earlier versions accepted a token again for 60
  minutes. Now a Bearer token works once. If the request has a session, that session carries
  the following requests. `CasAuthFilter` does not create a session, so a client without one
  needs a new token for each request, or the cache: `tokenCacheTtlSeconds(3600)` restores the
  old behaviour, with the risk described above. Without it, `getUserFromToken()` returns
  `null`.
- **No default signature secret.** With `enableSignatureValidation(true)` but no
  `signatureSecret`, requests are now sent unsigned and a warning is logged. Earlier versions
  signed with the public string `default-signature-secret`. One System ignores the signature.
- **A Bearer sign-in changes the session id.** The data in the session stays.
- **`return_url` is URL-encoded** in the redirect to your login page.
  `request.getParameter("return_url")` decodes it. A path that a browser could read as another
  site, such as `//example.com`, becomes `/`.
- **JJWT and Jackson no longer come with this package**, which never used them. If your own code
  does, declare them in your build file.
- **Log messages changed.** They no longer include exception texts, and a refused token is now
  logged as a warning with its HTTP status.

## Development

`mvn test` runs the tests against a small CAS server on 127.0.0.1.

## License

MIT
