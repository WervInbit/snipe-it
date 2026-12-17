# Agent Addendum - 2026-12-17 - PX13 Production Enrollment

## Scope and authorization

- The owner authorized a separate full production account for PX13, their
  secondary development device.
- The account must use a key generated on PX13. The existing `codex-agent`
  private key must not be copied or reused.
- This session changed production access control only. It did not deploy or
  restart the application, alter the database, or change containers/releases.

## Production account state

- Verified host: `inbit-snipeit-nuc12` at the established production address.
- Account: `px13-agent`, UID/GID 1003, home `/home/px13-agent`, shell
  `/bin/bash`, supplementary group `sudo`.
- Password state is locked. The SSH directory is owned by `px13-agent`, mode
  0700. `authorized_keys` is owned by `px13-agent`, mode 0600, and contains the
  single 95-byte PX13 ED25519 public key.
- Enrolled client-key fingerprint:
  `SHA256:Zw9gSrlVFiZVXI9mEParW36KJ7SswiE60gTiaj2v9lM` (`PX13 Snipe-IT`). The
  value computed from the hand-typed public-key file matched its handoff record
  before transfer and matched the installed server file afterward.
- Root-owned `/etc/sudoers.d/90-px13-agent` is mode 0440 and grants
  `px13-agent ALL=(ALL:ALL) NOPASSWD: ALL`. The complete sudoers configuration
  passed `visudo -cf`, and a non-interactive privilege test returned UID 0.
- The account was deliberately not added to the `docker` group. It has complete
  Docker access through `sudo`, avoiding a second implicit root path.

## Trust and runtime verification

- Production ED25519 SSH host-key fingerprint:
  `SHA256:vuhWWMz9g++hcJeRKSI7MbU9peZhUpFiZBntiGalBcA`.
- PX13 must compare this fingerprint through the private onboarding material
  before accepting the host. `StrictHostKeyChecking yes` and a dedicated known
  hosts file remain required.
- Effective SSH policy supports public-key authentication. Although the global
  server policy reports password authentication enabled, this account's locked
  password prevents password login; only the enrolled PX13 key can authenticate.
- Snipe-IT, Frigate and Docker systemd units remained active. An availability
  probe returned production health `{"status":"ok"}` and login HTTP 200.
- The NUC's local curl trust store does not contain the internal Inbit CA and
  therefore rejected the production certificate chain during a verified curl
  check. The availability probe was intentionally recorded separately. Import
  and verify the public Inbit CA on PX13; do not make insecure TLS permanent.

## PX13 key enrollment and pending acceptance

1. The passphrase-protected Ed25519 private key remains on PX13; only its public
   half was transferred and installed.
2. From PX13, compare the local public-key fingerprint with the enrolled client
   fingerprint above and compare the server host key with the pinned fingerprint.
3. Test strict pinned SSH, then `id`, `sudo -n id`, production unit state,
   HTTPS trust and read-only release inspection. Do not deploy during acceptance.
4. Record the successful PX13 login and CA-trust result in this handoff.

## Disable and revoke

For immediate revocation, remove the PX13 public-key line from
`authorized_keys`, lock the account and set its shell to `/usr/sbin/nologin`.
Remove `/etc/sudoers.d/90-px13-agent` only through a validated sudo session and
re-run `visudo -cf /etc/sudoers`. Delete the account/home only after confirming
that no required files remain. Keep the primary recovery account working until
the revocation has been independently verified.
