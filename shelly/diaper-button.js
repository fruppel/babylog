// Babylog diaper button: runs on a Shelly (Gen2 or later, e.g. Plug S Gen3) and turns the presses
// of a Shelly BLU RC Button 4 into diaper changes in Babylog.
//
// The remote sends BTHome v2 advertisements over Bluetooth; this script listens for them, and a
// single press of button 1-4 posts the matching change to POST /api/button/diapers. The token is
// created on the server with app:button:create (see docs/BUTTON.md).
//
// Every press is advertised several times with the same packet id, so the id is remembered and
// repeats are dropped. A request that fails is tried again a few times; the server treats a change
// of the same kind within a minute as the same press, so a retry never adds a second diaper.

const CONFIG = {
    url: "https://babylog.fruppel.de/api/button/diapers",
    token: "PASTE-THE-TOKEN-HERE",
    // MAC address of the remote, lower case with colons. Shown in the Shelly app once paired, or
    // printed by this script for every BTHome device it hears while it is empty.
    mac: "",
    // What buttons 1-4 log, in the order the remote reports them.
    buttons: [
        { wet: false, dirty: false },  // Trocken
        { wet: true, dirty: false },   // Nass
        { wet: false, dirty: true },   // Voll
        { wet: true, dirty: true }     // Beides
    ],
    retries: 3,
    retryDelayMs: 5000
};

const BTHOME_UUID = "fcd2";
const OBJECT_PACKET_ID = 0x00;
const OBJECT_BUTTON = 0x3a;
// The RC Button 4 sends 0xfe as the button goes down and 1 once it knows the press was single;
// only the latter counts.
const PRESS_SINGLE = 1;

// Value size in bytes of the BTHome objects a Shelly BLU device may send, or 0 for an id not
// listed. Parsing stops there, because without its size the objects after it cannot be found.
function objectSize(id) {
    if (id === 0x05) {
        return 3;
    }
    if (id === 0x02 || id === 0x03 || id === 0x3f || id === 0x45) {
        return 2;
    }
    if (id === 0x00 || id === 0x01 || id === 0x1a || id === 0x20 || id === 0x2d || id === 0x2e || id === 0x3a) {
        return 1;
    }
    return 0;
}

let lastPacketId = null;
let warnedEncrypted = false;

// Shelly's String.at() answers the byte as a number; standard JavaScript answers a one-character
// string. Accepting both keeps the parser testable outside the device.
function byteAt(data, i) {
    const value = data.at(i);
    return typeof value === "number" ? value : value.charCodeAt(0);
}

// Returns { packetId, buttons: [values in order] } or null if the data is not plain BTHome v2.
function parseBthome(data) {
    if (typeof data !== "string" || data.length < 1) {
        return null;
    }
    const info = byteAt(data, 0);
    if ((info >> 5) !== 2) {
        return null;
    }
    if (info & 0x01) {
        if (!warnedEncrypted) {
            print("The remote sends encrypted BTHome data; turn encryption off in the Shelly app.");
            warnedEncrypted = true;
        }
        return null;
    }

    const result = { packetId: null, buttons: [] };
    let i = 1;
    while (i < data.length) {
        const id = byteAt(data, i);
        const size = objectSize(id);
        if (size === 0 || i + size >= data.length) {
            break;
        }
        if (id === OBJECT_PACKET_ID) {
            result.packetId = byteAt(data, i + 1);
        } else if (id === OBJECT_BUTTON) {
            result.buttons.push(byteAt(data, i + 1));
        }
        i += 1 + size;
    }
    return result;
}

function post(change, attempt) {
    Shelly.call(
        "HTTP.Request",
        {
            method: "POST",
            url: CONFIG.url,
            headers: { "Authorization": "Button " + CONFIG.token, "Content-Type": "application/json" },
            body: JSON.stringify(change),
            timeout: 10
        },
        function (response, errorCode, errorMessage) {
            const code = response ? response.code : 0;
            if (code === 200 || code === 201) {
                print("Logged:", JSON.stringify(change), code === 200 ? "(repeat, already there)" : "");
                return;
            }
            print("Request failed:", code, errorCode, errorMessage, response ? response.body : "");
            // 401 and 422 will not get better by asking again.
            if (code === 401 || code === 422 || attempt >= CONFIG.retries) {
                return;
            }
            Timer.set(CONFIG.retryDelayMs, false, function () {
                post(change, attempt + 1);
            });
        }
    );
}

function onScan(event, result) {
    if (event !== BLE.Scanner.SCAN_RESULT || !result || !result.service_data) {
        return;
    }
    const data = result.service_data[BTHOME_UUID];
    if (data === undefined) {
        return;
    }
    if (CONFIG.mac === "") {
        print("BTHome device heard:", result.addr, "- put this into CONFIG.mac if it is the remote.");
        return;
    }
    if (result.addr !== CONFIG.mac) {
        return;
    }

    const parsed = parseBthome(data);
    if (parsed === null || parsed.packetId === null || parsed.packetId === lastPacketId) {
        return;
    }
    lastPacketId = parsed.packetId;

    for (let n = 0; n < parsed.buttons.length && n < CONFIG.buttons.length; n++) {
        if (parsed.buttons[n] === PRESS_SINGLE) {
            print("Button", n + 1, "pressed");
            post(CONFIG.buttons[n], 1);
        }
    }
}

// Start() fails harmlessly when the scanner already runs, e.g. for the Shelly's own BLU gateway.
BLE.Scanner.Start({ duration_ms: BLE.Scanner.INFINITE_SCAN, active: false });
BLE.Scanner.Subscribe(onScan);
print("Babylog diaper button: listening");
