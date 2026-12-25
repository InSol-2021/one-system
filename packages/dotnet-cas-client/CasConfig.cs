namespace CasSystem.Client;

/// <summary>
/// Configuration for CAS SSO Client.
/// </summary>
public class CasConfig
{
    /// <summary>CAS server URL (e.g., https://your-cas-server.com)</summary>
    /// <remarks>Internal/back-channel base used for server-to-server token validation.</remarks>
    public string ServerUrl { get; set; } = "";

    /// <summary>
    /// Public, browser-facing CAS base URL used ONLY to build the SSO login redirect.
    /// In a split-horizon deployment the browser must reach CAS at a public host that
    /// differs from the internal back-channel <see cref="ServerUrl"/>. Optional: when
    /// empty, the login URL falls back to <see cref="ServerUrl"/>.
    /// </summary>
    public string PublicUrl { get; set; } = "";

    /// <summary>Registered client ID</summary>
    public string ClientId { get; set; } = "";

    /// <summary>Registered client secret</summary>
    public string ClientSecret { get; set; } = "";

    /// <summary>Your callback address, for your own use: One System takes the one you registered.</summary>
    public string CallbackUrl { get; set; } = "";

    /// <summary>HMAC signature secret. There is no default.</summary>
    public string SignatureSecret { get; set; } = "";

    /// <summary>Enable HMAC request signing. One System ignores the signature.</summary>
    /// <remarks>Without a <see cref="SignatureSecret"/>, requests are sent unsigned.</remarks>
    public bool EnableSignatureValidation { get; set; } = false;

    /// <summary>Request timeout in seconds</summary>
    public int TimeoutSeconds { get; set; } = 30;

    /// <summary>Has no effect: TLS certificates are always verified, also when this is false.</summary>
    /// <remarks>
    /// Kept so that existing code compiles. For a CAS server with a private certificate
    /// authority, add that authority to the trust store of the machine.
    /// </remarks>
    public bool VerifySsl { get; set; } = true;

    /// <summary>
    /// How long, in seconds, to remember the user of a validated token, so that the middleware
    /// accepts the same <c>Authorization: Bearer</c> token again. The default is 0: off.
    /// </summary>
    /// <remarks>
    /// While an entry lives, anyone holding a copy of that token can sign in with it,
    /// including a copy taken from your callback URL.
    /// </remarks>
    public int TokenCacheTtlSeconds { get; set; } = 0;
}
