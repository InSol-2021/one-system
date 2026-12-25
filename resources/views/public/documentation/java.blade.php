@extends('public.documentation.layout')

@section('title', 'Java integration — One System CAS SSO')
@section('description', 'Integrate Java and Spring Boot applications with One System CAS single sign-on using the cas-client library.')

@section('content')
<section class="border-b border-[var(--color-line)] pb-10 mb-12">
    <div class="">
        <div class="flex items-center gap-3 mb-4">
            <span class="os-icon-tile os-icon-tile-ink">
                <i class="fab fa-java"></i>
            </span>
            <div>
                <p class="os-eyebrow">Integration guide</p>
                <h1 class="text-3xl font-semibold text-[var(--color-ink)] tracking-tight leading-tight">{{ $javaGuide['title'] }}</h1>
            </div>
        </div>
        <p class="text-lg text-[var(--color-muted)] leading-relaxed mb-5">{{ $javaGuide['description'] }}</p>
        <div class="flex flex-wrap gap-2">
            <span class="os-badge"><i class="fas fa-clock"></i> 8 min setup</span>
            <span class="os-badge"><i class="fas fa-signal"></i> Intermediate</span>
            <span class="os-badge">Java 17+</span>
            <span class="os-badge">cas-client 2.0.0</span>
        </div>
    </div>
</section>

<nav class="mb-12 os-card os-card-pad">
    <h2 class="text-xs font-semibold text-[var(--color-faint)] uppercase tracking-widest mb-3">On this page</h2>
    <ol class="space-y-1.5 text-sm text-[var(--color-accent)]">
        <li><a href="#dependency" class="hover:text-[var(--color-accent-strong)]">1. Add the dependency</a></li>
        <li><a href="#client" class="hover:text-[var(--color-accent-strong)]">2. Configure the client</a></li>
        <li><a href="#filter" class="hover:text-[var(--color-accent-strong)]">3. Register the auth filter</a></li>
        <li><a href="#callback" class="hover:text-[var(--color-accent-strong)]">4. Handle the SSO callback</a></li>
        <li><a href="#manual" class="hover:text-[var(--color-accent-strong)]">5. Manual auth &amp; roles</a></li>
        <li><a href="#reference" class="hover:text-[var(--color-accent-strong)]">6. API reference</a></li>
        <li><a href="#credential-linking" class="hover:text-[var(--color-accent-strong)]">7. Credential linking (POST /auth/validate)</a></li>
    </ol>
</nav>

<section class="mb-12">
    <p class="text-[var(--color-ink-2)] leading-relaxed">
        The <code class="os-code-inline">cas-client</code> library wraps the One System CAS SSO protocol for any Java
        framework. It ships a programmatic <code class="os-code-inline">CasClient</code>, a configuration builder
        (<code class="os-code-inline">CasConfig</code>), and a drop-in servlet filter
        (<code class="os-code-inline">CasAuthFilter</code>) for protecting routes. It depends on OkHttp, Gson,
        and SLF4J, targets Java 17, and is built against the
        <code class="os-code-inline">javax.servlet</code> API (servlet-api 4.0.1) — so it works with Spring Boot 2.7.x,
        Jakarta EE 8 / Java EE servlet containers, and plain Java.
    </p>
</section>

<section id="dependency" class="mb-12">
    <h2 class="text-xl font-semibold text-[var(--color-ink)] mb-2">1. Add the dependency</h2>
    <p class="text-[var(--color-muted)] mb-4">Add <code class="os-code-inline">io.github.insol-dev:cas-client</code> to your build.</p>

    <div class="os-codeblock mb-4">
        <div class="os-codeblock-head"><span>pom.xml</span><span>Maven</span></div>
        <pre><code>&lt;dependency&gt;
    &lt;groupId&gt;io.github.insol-dev&lt;/groupId&gt;
    &lt;artifactId&gt;cas-client&lt;/artifactId&gt;
    &lt;version&gt;2.0.0&lt;/version&gt;
&lt;/dependency&gt;</code></pre>
    </div>

    <div class="os-codeblock">
        <div class="os-codeblock-head"><span>build.gradle</span><span>Gradle</span></div>
        <pre><code>implementation 'io.github.insol-dev:cas-client:2.0.0'</code></pre>
    </div>

    <div class="os-alert mt-4">
        <i class="fas fa-info-circle mt-0.5 text-[var(--color-accent)]"></i>
        <div>
            Requires <strong>Java 17+</strong>. The package targets the
            <code class="os-code-inline">javax.servlet</code> API (servlet-api 4.0.1), so use
            <strong>Spring Boot 2.7.x</strong> — Spring Boot 3 moved to
            <code class="os-code-inline">jakarta.servlet</code> and is not binary-compatible with
            <code class="os-code-inline">CasAuthFilter</code>. Transitive dependencies are OkHttp 4.12, Gson 2.10,
            and SLF4J 2.0.
        </div>
    </div>
</section>

<section id="client" class="mb-12">
    <h2 class="text-xl font-semibold text-[var(--color-ink)] mb-2">2. Configure the client</h2>
    <p class="text-[var(--color-muted)] mb-4">
        Build a <code class="os-code-inline">CasConfig</code> with your CAS server URL, client ID, and client
        secret, then expose a singleton <code class="os-code-inline">CasClient</code>. Keep the client secret in
        the environment — it is only ever used server to server.
    </p>

    <div class="os-codeblock mb-4">
        <div class="os-codeblock-head"><span>CasConfiguration.java</span><span>Spring Boot</span></div>
        <pre><code>import com.cassystem.client.CasClient;
import com.cassystem.client.CasConfig;
import org.springframework.context.annotation.Bean;
import org.springframework.context.annotation.Configuration;

@Configuration
public class CasConfiguration {

    @Bean
    public CasClient casClient() {
        CasConfig config = new CasConfig(
            System.getenv("CAS_SERVER_URL"),     // e.g. https://your-cas-server.com
            System.getenv("CAS_CLIENT_ID"),
            System.getenv("CAS_CLIENT_SECRET")
        ).callbackUrl("https://your-app.com/cas/callback");

        return new CasClient(config);
    }
}</code></pre>
    </div>

    <div class="os-alert mb-2">
        <i class="fas fa-info-circle mt-0.5 text-[var(--color-accent)]"></i>
        <div>
            Use the address of the CAS server that answers directly, usually the one with
            <code class="os-code-inline">https://</code>. The client does not follow redirects, because they would hand
            token and client secret to another server. <code class="os-code-inline">timeoutSeconds(int)</code> sets the
            time limit; the default is 30 seconds. <code class="os-code-inline">verifySsl(boolean)</code> has no effect:
            certificates are always verified. <code class="os-code-inline">enableSignatureValidation(boolean)</code> and
            <code class="os-code-inline">signatureSecret(String)</code> add a request signature, which One System ignores.
        </div>
    </div>
</section>

<section id="filter" class="mb-12">
    <h2 class="text-xl font-semibold text-[var(--color-ink)] mb-2">3. Register the auth filter</h2>
    <p class="text-[var(--color-muted)] mb-4">
        <code class="os-code-inline">CasAuthFilter</code> is a standard servlet filter. Register it with a
        <code class="os-code-inline">FilterRegistrationBean</code> and map the URL patterns you want to protect.
        It looks for an authenticated user in the session or a <code class="os-code-inline">Bearer</code> token in the
        <code class="os-code-inline">Authorization</code> header, and otherwise redirects to your login URL (or returns
        <code class="os-code-inline">401</code> for JSON requests). With a role as the last argument, it also answers
        <code class="os-code-inline">403</code> to users who do not have that role.
    </p>

    <div class="os-codeblock">
        <div class="os-codeblock-head"><span>CasConfiguration.java</span><span>Filter registration</span></div>
        <pre><code>import com.cassystem.client.CasAuthFilter;
import com.cassystem.client.CasClient;
import org.springframework.boot.web.servlet.FilterRegistrationBean;
import org.springframework.context.annotation.Bean;

@Bean
public FilterRegistrationBean&lt;CasAuthFilter&gt; casAuthFilter(CasClient casClient) {
    FilterRegistrationBean&lt;CasAuthFilter&gt; reg = new FilterRegistrationBean&lt;&gt;();
    reg.setFilter(new CasAuthFilter(casClient));
    reg.setName("casAuthFilter");
    reg.addUrlPatterns("/dashboard/*", "/profile/*");
    reg.setOrder(1);
    return reg;
}

// Only for users with the role "admin". The callback in step 4 adds the role.
@Bean
public FilterRegistrationBean&lt;CasAuthFilter&gt; casAdminFilter(CasClient casClient) {
    FilterRegistrationBean&lt;CasAuthFilter&gt; reg = new FilterRegistrationBean&lt;&gt;();
    // (casClient, loginUrl, requiredRoles...)
    reg.setFilter(new CasAuthFilter(casClient, "/auth/login", "admin"));
    reg.setName("casAdminFilter");
    reg.addUrlPatterns("/admin/*");
    reg.setOrder(2);
    return reg;
}</code></pre>
    </div>

    <div class="os-alert os-alert-warning mt-4">
        <i class="fas fa-triangle-exclamation mt-0.5"></i>
        <div>
            Give each filter its own name with <code class="os-code-inline">setName</code>. Spring Boot registers only the
            first of several filters with the same name, and the pages of the others are then open to everybody.
        </div>
    </div>

    <div class="os-alert mt-4">
        <i class="fas fa-info-circle mt-0.5 text-[var(--color-accent)]"></i>
        <div>
            The filter puts the user on the request, so your controllers can read it with
            <code class="os-code-inline">request.getAttribute("cas_user")</code>.
        </div>
    </div>
</section>

<section id="callback" class="mb-12">
    <h2 class="text-xl font-semibold text-[var(--color-ink)] mb-2">4. Handle the SSO callback</h2>
    <p class="text-[var(--color-muted)] mb-4">
        Redirect unauthenticated users to <code class="os-code-inline">casClient.getLoginUrl()</code>. The CAS server
        authenticates them and redirects back to your registered <code class="os-code-inline">callbackUrl</code> with a
        single-use <code class="os-code-inline">token</code> query parameter. Validate it server to server, then store the
        user in the session to create your app's own session.
    </p>

    <div class="os-codeblock">
        <div class="os-codeblock-head"><span>CasController.java</span><span>Spring MVC</span></div>
        <pre><code>import com.cassystem.client.CasClient;
import javax.servlet.http.HttpServletRequest;
import javax.servlet.http.HttpSession;
import org.springframework.http.HttpStatus;
import org.springframework.stereotype.Controller;
import org.springframework.web.bind.annotation.*;
import org.springframework.web.server.ResponseStatusException;

import java.util.List;
import java.util.Map;
import java.util.Set;

@Controller
public class CasController {

    // The One System ids of your administrators. Read them from your own database.
    private static final Set&lt;Long&gt; ADMINISTRATORS = Set.of(7L, 12L);

    private final CasClient casClient;

    public CasController(CasClient casClient) {
        this.casClient = casClient;
    }

    // Kick off SSO: send the browser to the CAS server
    @GetMapping("/auth/login")
    public String login() {
        return "redirect:" + casClient.getLoginUrl();
    }

    // Registered callback_url — token arrives as a query param
    @GetMapping("/cas/callback")
    public String callback(@RequestParam("token") String token, HttpServletRequest request) {
        // Server-to-server validation (single use)
        Map&lt;String, Object&gt; user = casClient.validateToken(token);

        if (user == null) {
            throw new ResponseStatusException(HttpStatus.UNAUTHORIZED, "Sign-in failed");
        }
        if (ADMINISTRATORS.contains(user.get("id"))) {
            user.put("roles", List.of("admin"));
        }

        // Create the app's own session. An id from before the login must not work after it.
        HttpSession session = request.getSession();
        request.changeSessionId();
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
}</code></pre>
    </div>

    <div class="os-alert mt-4">
        <i class="fas fa-shield-halved mt-0.5 text-[var(--color-accent)]"></i>
        <div>
            <code class="os-code-inline">validateToken</code> POSTs <code class="os-code-inline">{ token, client_id, client_secret }</code>
            to <code class="os-code-inline">/api/validate-token</code>. On success the server returns
            <code class="os-code-inline">{ valid: true, user: {...}, expires_at }</code> and the library hands you the
            <code class="os-code-inline">user</code> map. Tokens are single-use — validate once, then rely on your session.
        </div>
    </div>

    <ul class="text-sm text-[var(--color-ink-2)] leading-relaxed space-y-2 list-disc pl-5 mt-6">
        <li>
            <strong>Roles.</strong> One System does not send roles. Role checks refuse everybody unless your application adds
            a role to the user itself, as the callback above does. A user who signs in with a
            <code class="os-code-inline">Bearer</code> token gets no role, so a filter that asks for one answers
            <code class="os-code-inline">403</code>.
        </li>
        <li>
            <strong>Linked accounts.</strong> People can connect their One System account with an account they already have in
            your application. One System then sends the name of that account in both
            <code class="os-code-inline">username</code> and <code class="os-code-inline">email</code>, together with
            <code class="os-code-inline">is_linked: true</code>. So <code class="os-code-inline">email</code> is not always an
            address. Look for an existing account of your own by name only if
            <code class="os-code-inline">is_linked</code> is <code class="os-code-inline">true</code>; otherwise recognise people
            by <code class="os-code-inline">id</code>, which never changes.
        </li>
        <li>
            <strong>The requested page.</strong> One System always returns to the callback address that you registered. The
            filter adds the path that somebody asked for to your login address, as
            <code class="os-code-inline">return_url</code>. To go back there, keep it in the session when
            <code class="os-code-inline">/auth/login</code> is called, and use it at the end of the callback. Accept only a path
            that starts with <code class="os-code-inline">/</code> and a letter or digit, because anybody can write another
            address there.
        </li>
        <li>
            <strong>Signing out</strong> of your application does not end the session at One System. To end that too, send the
            browser to <code class="os-code-inline">{CAS URL}/auth/logout</code>, where the person confirms it.
        </li>
    </ul>
</section>

<section id="manual" class="mb-12">
    <h2 class="text-xl font-semibold text-[var(--color-ink)] mb-2">5. Manual auth &amp; roles</h2>
    <p class="text-[var(--color-muted)] mb-4">
        Beyond the filter, <code class="os-code-inline">CasClient</code> exposes helpers for token validation,
        service-to-service token issuance, and role checks. The user map contains
        <code class="os-code-inline">id</code> (a <code class="os-code-inline">Long</code>),
        <code class="os-code-inline">username</code> and <code class="os-code-inline">email</code>, and for a linked account
        <code class="os-code-inline">is_linked</code>. The role checks look for a list of strings that your application has
        stored under <code class="os-code-inline">roles</code>.
    </p>

    <div class="os-codeblock">
        <div class="os-codeblock-head"><span>Usage.java</span><span>CasClient API</span></div>
        <pre><code>// Build the CAS login URL (server resolves the registered callback)
String loginUrl = casClient.getLoginUrl();

// Validate a single-use token -> user map, or null
Map&lt;String, Object&gt; user = casClient.validateToken(token);
if (user != null) {
    Long id         = (Long) user.get("id");
    String username = (String) user.get("username");
}

// Optional cache for repeated Bearer calls: null unless tokenCacheTtlSeconds is set
Map&lt;String, Object&gt; cached = casClient.getUserFromToken(token);

// Service-to-service token issuance (uses client credentials)
Map&lt;String, Object&gt; tokenData = casClient.generateSSOToken("john_doe");
// -> { redirect_url, token }

// Check the roles that your application has added to the user
boolean isAdmin = casClient.userHasRole(user, "admin");
boolean isStaff = casClient.userHasAnyRole(user, "admin", "manager");
boolean isBoth  = casClient.userHasAllRoles(user, "admin", "manager");</code></pre>
    </div>
</section>

<section id="reference" class="mb-12">
    <h2 class="text-xl font-semibold text-[var(--color-ink)] mb-4">6. API reference</h2>

    <div class="os-card overflow-x-auto">
        <table class="w-full text-sm">
            <thead>
                <tr class="border-b border-[var(--color-line)] bg-[var(--color-surface-2)] text-left">
                    <th class="px-4 py-2.5 font-semibold text-[var(--color-ink-2)]">Method</th>
                    <th class="px-4 py-2.5 font-semibold text-[var(--color-ink-2)]">Description</th>
                </tr>
            </thead>
            <tbody class="text-[var(--color-ink-2)]">
                <tr class="border-b border-[var(--color-line)]">
                    <td class="px-4 py-2.5"><code class="os-code-inline">getLoginUrl()</code></td>
                    <td class="px-4 py-2.5 text-[var(--color-muted)]">Build the CAS SSO login URL for the configured client. <code class="os-code-inline">getLoginUrl(returnUrl)</code> gives the same: the argument is not sent.</td>
                </tr>
                <tr class="border-b border-[var(--color-line)]">
                    <td class="px-4 py-2.5"><code class="os-code-inline">validateToken(token)</code></td>
                    <td class="px-4 py-2.5 text-[var(--color-muted)]">Validate a token server to server; returns the user map with at least <code class="os-code-inline">id</code> and <code class="os-code-inline">username</code>, or <code class="os-code-inline">null</code>.</td>
                </tr>
                <tr class="border-b border-[var(--color-line)]">
                    <td class="px-4 py-2.5"><code class="os-code-inline">getUserFromToken(token)</code></td>
                    <td class="px-4 py-2.5 text-[var(--color-muted)]">Return the user of a token from the optional cache; <code class="os-code-inline">null</code> unless <code class="os-code-inline">tokenCacheTtlSeconds</code> is set.</td>
                </tr>
                <tr class="border-b border-[var(--color-line)]">
                    <td class="px-4 py-2.5"><code class="os-code-inline">generateSSOToken(username)</code></td>
                    <td class="px-4 py-2.5 text-[var(--color-muted)]">Issue an SSO token for a user via client credentials.</td>
                </tr>
                <tr class="border-b border-[var(--color-line)]">
                    <td class="px-4 py-2.5"><code class="os-code-inline">logout(token)</code></td>
                    <td class="px-4 py-2.5 text-[var(--color-muted)]">Remove the token from the optional cache unless it is <code class="os-code-inline">null</code>, and call <code class="os-code-inline">POST /api/logout</code>. The call comes from your server, so it does not end the session in the browser.</td>
                </tr>
                <tr class="border-b border-[var(--color-line)]">
                    <td class="px-4 py-2.5"><code class="os-code-inline">userHasRole(user, role)</code></td>
                    <td class="px-4 py-2.5 text-[var(--color-muted)]">Check a single role. The roles come from your application.</td>
                </tr>
                <tr class="border-b border-[var(--color-line)]">
                    <td class="px-4 py-2.5"><code class="os-code-inline">userHasAnyRole(user, roles...)</code></td>
                    <td class="px-4 py-2.5 text-[var(--color-muted)]">Check whether the user has any of the roles.</td>
                </tr>
                <tr>
                    <td class="px-4 py-2.5"><code class="os-code-inline">userHasAllRoles(user, roles...)</code></td>
                    <td class="px-4 py-2.5 text-[var(--color-muted)]">Check whether the user has all of the roles.</td>
                </tr>
            </tbody>
        </table>
    </div>

    <div class="os-alert os-alert-success mt-6">
        <i class="fas fa-check-circle mt-0.5"></i>
        <div><strong>Done.</strong> The filter intercepts protected routes, validates CAS tokens, and populates the
            <code class="os-code-inline">cas_user</code> attribute for your controllers.</div>
    </div>
</section>

<section id="credential-linking" class="mb-12">
    <h2 class="text-xl font-semibold text-[var(--color-ink)] mb-2">7. Credential linking (POST /auth/validate)</h2>
    <p class="text-[var(--color-muted)] mb-4">
        When a user links a client account in the CAS dashboard whose username or email differs from their own CAS identity,
        CAS validates their password server-to-server via <code class="os-code-inline">POST /auth/validate</code>
        (<code class="os-code-inline">{"username": "...", "password": "..."}</code> &rarr; <code class="os-code-inline">200 {"valid": true}</code>).
    </p>
    <div class="os-codeblock">
        <div class="os-codeblock-head"><span>AuthValidationController.java</span><span>Spring Boot</span></div>
        <pre><code>@PostMapping("/auth/validate")
public ResponseEntity&lt;Map&lt;String, Object&gt;&gt; validate(@RequestBody Map&lt;String, String&gt; body) {
    String username = body.get("username");
    String password = body.get("password");
    boolean ok = userService.verifyPassword(username, password);
    return ok
        ? ResponseEntity.ok(Map.of("valid", true))
        : ResponseEntity.status(HttpStatus.UNAUTHORIZED).body(Map.of("valid", false));
}</code></pre>
    </div>
    @include('public.documentation.partials.credential-check-note')
</section>

<section class="border-t border-[var(--color-line)] pt-10">
    <h2 class="text-xs font-semibold text-[var(--color-faint)] uppercase tracking-widest mb-4">Next steps</h2>
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <a href="{{ route('docs.api.overview') }}" class="os-card os-card-hover flex items-center gap-3 p-4">
            <i class="fas fa-code text-[var(--color-muted)]"></i>
            <span class="text-sm font-medium text-[var(--color-ink-2)]">API reference</span>
        </a>
        <a href="{{ route('docs.security') }}" class="os-card os-card-hover flex items-center gap-3 p-4">
            <i class="fas fa-shield-halved text-[var(--color-muted)]"></i>
            <span class="text-sm font-medium text-[var(--color-ink-2)]">Security guide</span>
        </a>
        <a href="{{ route('docs.deployment') }}" class="os-card os-card-hover flex items-center gap-3 p-4">
            <i class="fas fa-server text-[var(--color-muted)]"></i>
            <span class="text-sm font-medium text-[var(--color-ink-2)]">Deployment</span>
        </a>
    </div>
</section>
@endsection
