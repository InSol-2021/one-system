//! Stops people from guessing passwords.
//!
//! Counts wrong passwords for 15 minutes: for each account, and for each address, so
//! that nobody can try one password on many accounts. The counts are in memory. If your
//! app runs in several processes, keep them in your database instead.

use std::collections::HashMap;
use std::net::IpAddr;
use std::sync::{Arc, Mutex};
use std::time::{Duration, Instant};

const WINDOW: Duration = Duration::from_secs(15 * 60);
const PER_ACCOUNT: u32 = 10;
const PER_ADDRESS: u32 = 100; // All password checks of the CAS server come from one address.

/// Time of the first wrong password, and the number of wrong passwords.
type Count = (Instant, u32);

#[derive(Clone, Default)]
pub struct GuessLimit {
    counts: Arc<Mutex<HashMap<String, Count>>>,
}

impl GuessLimit {
    /// Call this before each password check. False: too many wrong passwords, do not check.
    ///
    /// The password counts as wrong until `take_back`. Otherwise many requests at the same
    /// moment would all pass.
    pub fn try_count(&self, username: &str, address: IpAddr) -> bool {
        let mut counts = self.counts.lock().unwrap();
        let now = Instant::now();
        counts.retain(|_, (first, _)| now.duration_since(*first) < WINDOW);

        let limits = limits(username, address);
        let too_many =
            |(key, most): &(String, u32)| counts.get(key).is_some_and(|(_, wrong)| wrong >= most);
        if limits.iter().any(too_many) {
            return false;
        }
        for (key, _) in limits {
            counts.entry(key).or_insert((now, 0)).1 += 1;
        }
        true
    }

    /// Call this after a correct password.
    pub fn take_back(&self, username: &str, address: IpAddr) {
        let mut counts = self.counts.lock().unwrap();
        for (key, _) in limits(username, address) {
            if let Some((_, wrong)) = counts.get_mut(&key) {
                *wrong -= 1;
                if *wrong == 0 {
                    counts.remove(&key);
                }
            }
        }
    }
}

fn limits(username: &str, address: IpAddr) -> [(String, u32); 2] {
    let name: String = username.to_lowercase().chars().take(100).collect();
    [
        // Unknown names count too. Otherwise the reply tells who has an account.
        (format!("account {name}"), PER_ACCOUNT),
        (format!("address {address}"), PER_ADDRESS),
    ]
}
