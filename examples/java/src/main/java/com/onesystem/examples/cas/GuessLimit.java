package com.onesystem.examples.cas;

import org.springframework.stereotype.Component;

import java.util.HashMap;
import java.util.Locale;
import java.util.Map;
import java.util.concurrent.TimeUnit;

/**
 * Stops people from guessing passwords.
 *
 * <p>Counts wrong passwords for 15 minutes: for each account, and for each address,
 * so that nobody can try one password on many accounts. The counts are in memory.
 * If your app runs in several processes, keep them in your database instead.</p>
 */
@Component
public class GuessLimit {

    private static final long WINDOW_NANOS = TimeUnit.MINUTES.toNanos(15);
    private static final int PER_ACCOUNT = 10;
    private static final int PER_ADDRESS = 100; // All password checks of the CAS server come from one address.

    private static final class Count {
        final long firstAt = System.nanoTime();
        int wrong;
    }

    private final Map<String, Count> counts = new HashMap<>();

    /**
     * Call this before each password check.
     *
     * <p>The password counts as wrong until {@link #takeBack}. Otherwise many requests
     * at the same moment would all pass.</p>
     *
     * @return {@code false} after too many wrong passwords: do not check this one
     */
    public synchronized boolean tryCount(String username, String address) {
        long now = System.nanoTime();
        counts.values().removeIf(count -> now - count.firstAt >= WINDOW_NANOS);

        Map<String, Integer> limits = limits(username, address);
        for (Map.Entry<String, Integer> limit : limits.entrySet()) {
            Count count = counts.get(limit.getKey());
            if (count != null && count.wrong >= limit.getValue()) {
                return false;
            }
        }
        for (String key : limits.keySet()) {
            counts.computeIfAbsent(key, k -> new Count()).wrong++;
        }
        return true;
    }

    /** Call this after a correct password. */
    public synchronized void takeBack(String username, String address) {
        for (String key : limits(username, address).keySet()) {
            counts.computeIfPresent(key, (k, count) -> --count.wrong > 0 ? count : null);
        }
    }

    private static Map<String, Integer> limits(String username, String address) {
        String name = username == null ? "" : username.toLowerCase(Locale.ROOT);
        return Map.of(
                // Unknown names count too. Otherwise the reply tells who has an account.
                "account " + name.substring(0, Math.min(100, name.length())), PER_ACCOUNT,
                "address " + address, PER_ADDRESS);
    }
}
