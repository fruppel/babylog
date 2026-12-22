# Diaper button

A Shelly BLU RC Button 4 next to the changing table logs a diaper change with one press, without a
phone. The remote sends its presses over Bluetooth (BTHome v2); a mains-powered Shelly in range
(a Plug S Gen3 here) runs `shelly/diaper-button.js`, which posts each single press to Babylog.

| Button | Logs |
|---|---|
| 1 | Nass (wet) |
| 2 | Voll (dirty) |
| 3 | Beides (both) |
| 4 | Trocken (dry) |

Only single presses count; double and long presses are ignored. The mapping is `CONFIG.buttons` in
the script.

## Server side

The button authenticates with a **ButtonToken**, not a user's sign-in: it can add a diaper change to
one baby and do nothing else, never expires, and is revoked on its own. Entries carry the caregiver
who created the token as their creator; when that person stops being a caregiver of the baby, the
token stops working.

```bash
# On the server (container babylog-backend); locally: make console ARGS='...'
docker exec babylog-backend php bin/console app:button:create <baby-id> <caregiver-email> --label=Wickeltisch
docker exec babylog-backend php bin/console app:button:list
docker exec babylog-backend php bin/console app:button:revoke <id>
```

The token is printed once and only its hash is stored. The baby id is in the app's API responses
(`GET /api/babies`) or in `app:button:list` of an existing token.

The endpoint:

```
POST /api/button/diapers
Authorization: Button <token>
{"wet": true, "dirty": false}
```

`201` with the new change, or `200` with the existing one when a change of the same kind was logged
in the last 60 seconds — a retried or repeated press is not a second diaper. `401` for an unknown or
invalid token, `422` for a body without both flags.

## Setting up the Shelly

1. Update the Plug and the remote to current firmware in the Shelly app.
2. Pair the remote over Bluetooth (any button four times: the LED flashes blue). Leave BTHome
   encryption off; the script cannot read encrypted packets.
3. In the Plug's web interface (its IP address in the browser): *Scripts* → *Create script*, paste
   `shelly/diaper-button.js`, set `CONFIG.token`. Leave `CONFIG.mac` empty at first.
4. Start the script and press a button: the console prints the MAC address of every BTHome device
   it hears. Put the remote's into `CONFIG.mac`, save, restart, and enable *Run on startup*.
5. Press each button once and check the app; the console prints the server's answer.

The Plug has to stay powered and within Bluetooth range of the remote, ideally in the same room.
Switching the Plug's relay off does not stop the script.
