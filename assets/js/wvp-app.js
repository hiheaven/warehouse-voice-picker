(function () {
    "use strict";

    let products = [];
    let fuse = null;
    let pickList = {};
    let recognition = null;
    let mediaRecorder = null;
    let audioChunks = [];

    function $(id) {
        return document.getElementById(id);
    }

    function setStatus(message) {
        const el = $("wvp-status");
        if (el) el.textContent = message || "";
    }

    function normalizeText(text) {
        return String(text || "")
            .toLowerCase()
            .normalize("NFD")
            .replace(/[\u0300-\u036f]/g, "")
            .replace(/[^\w\s]/g, " ")
            .replace(/\s+/g, " ")
            .trim();
    }

    function parseCommand(text) {
        let clean = normalizeText(text);

        const actionWords = [
            "add", "them", "thêm", "lay", "lấy", "chon", "chọn", "put", "pick",
            "get", "cho", "toi", "tôi", "vo", "vô", "vao", "vào", "item", "product"
        ];

        actionWords.forEach(word => {
            clean = clean.replace(new RegExp("\\b" + normalizeText(word) + "\\b", "g"), "");
        });

        clean = clean.replace(/\s+/g, " ").trim();

        let qty = 1;

        const numberWords = {
            "one": 1, "two": 2, "three": 3, "four": 4, "five": 5,
            "six": 6, "seven": 7, "eight": 8, "nine": 9, "ten": 10,
            "mot": 1, "một": 1, "hai": 2, "ba": 3, "bon": 4, "bốn": 4,
            "nam": 5, "năm": 5, "sau": 6, "sáu": 6, "bay": 7, "bảy": 7,
            "tam": 8, "tám": 8, "chin": 9, "chín": 9, "muoi": 10, "mười": 10
        };

        for (const word in numberWords) {
            const normWord = normalizeText(word);
            const regex = new RegExp("\\b" + normWord + "\\b");
            if (regex.test(clean)) {
                qty = numberWords[word];
                clean = clean.replace(regex, "");
                break;
            }
        }

        const digitMatch = clean.match(/\b\d+\b/);
        if (digitMatch) {
            qty = parseInt(digitMatch[0], 10);
            clean = clean.replace(digitMatch[0], "");
        }

        return {
            qty: qty || 1,
            search: clean.replace(/\s+/g, " ").trim()
        };
    }

    function buildSearchRows(items) {
        const rows = [];

        items.forEach(product => {
            const phrases = [];

            if (product.name) phrases.push(product.name);

            if (product.sku) {
                phrases.push(product.sku);
                phrases.push("number " + product.sku);
                phrases.push("item " + product.sku);
                phrases.push("so " + product.sku);
                phrases.push("số " + product.sku);
                phrases.push("sku " + product.sku);
            }

            if (Array.isArray(product.aliases)) {
                product.aliases.forEach(alias => {
                    if (alias) phrases.push(alias);
                });
            }

            phrases.forEach(phrase => {
                rows.push({
                    phrase: normalizeText(phrase),
                    product: product
                });
            });
        });

        return rows;
    }

    function matchProduct(searchText) {
        if (!fuse || !searchText) return null;
        const results = fuse.search(normalizeText(searchText));
        if (!results.length) return null;

        const best = results[0];
        return {
            product: best.item.product,
            score: best.score,
            confidence: Math.max(0, Math.round((1 - best.score) * 100))
        };
    }

    function escapeHtml(text) {
        const div = document.createElement("div");
        div.textContent = String(text ?? "");
        return div.innerHTML;
    }

    function addToPickList(product, qty, confidence) {
        const key = product.id;
        if (!pickList[key]) {
            pickList[key] = {
                id: product.id,
                sku: product.sku || "",
                name: product.name || "",
                qty: 0,
                confidence: confidence || ""
            };
        }
        pickList[key].qty += qty;
        pickList[key].confidence = confidence || pickList[key].confidence;
        renderPickList();
    }

    function renderPickList() {
        const tbody = $("wvp-pick-list");
        if (!tbody) return;
        tbody.innerHTML = "";

        Object.values(pickList).forEach(item => {
            const tr = document.createElement("tr");
            tr.innerHTML = `
                <td>${escapeHtml(item.sku)}</td>
                <td>${escapeHtml(item.name)}</td>
                <td><input class="wvp-qty" data-id="${item.id}" type="number" min="1" value="${item.qty}"></td>
                <td>${escapeHtml(item.confidence)}%</td>
                <td><button type="button" class="wvp-remove" data-id="${item.id}">Remove</button></td>
            `;
            tbody.appendChild(tr);
        });

        tbody.querySelectorAll(".wvp-remove").forEach(btn => {
            btn.addEventListener("click", function () {
                delete pickList[this.dataset.id];
                renderPickList();
            });
        });

        tbody.querySelectorAll(".wvp-qty").forEach(input => {
            input.addEventListener("change", function () {
                const id = this.dataset.id;
                if (pickList[id]) {
                    pickList[id].qty = Math.max(1, parseInt(this.value, 10) || 1);
                }
            });
        });
    }

    async function loadIndex() {
        setStatus("Loading product index...");

        try {
            const response = await fetch(WVP_DATA.indexUrl + "?v=" + Date.now());
            if (!response.ok) throw new Error("Index not found");

            const data = await response.json();
            products = data.products || [];

            const rows = buildSearchRows(products);
            fuse = new Fuse(rows, {
                keys: ["phrase"],
                includeScore: true,
                threshold: 0.35,
                ignoreLocation: true
            });

            setStatus("Loaded " + products.length + " products.");
        } catch (err) {
            setStatus("Could not load product index. Please rebuild index in Voice Picker settings.");
        }
    }

    function processInput() {
        const input = $("wvp-command");
        const resultBox = $("wvp-result");
        const parsed = parseCommand(input.value);

        if (!parsed.search) {
            resultBox.innerHTML = `<div class="wvp-error">No product text found.</div>`;
            return;
        }

        const match = matchProduct(parsed.search);

        if (!match || match.score > 0.35) {
            resultBox.innerHTML = `<div class="wvp-error">Not found: ${escapeHtml(parsed.search)}</div>`;
            return;
        }

        addToPickList(match.product, parsed.qty, match.confidence);

        resultBox.innerHTML = `
            <div class="wvp-success">
                Found: <strong>${escapeHtml(match.product.name)}</strong><br>
                SKU: ${escapeHtml(match.product.sku || "")}<br>
                Qty: ${parsed.qty}<br>
                Confidence: ${match.confidence}%
            </div>
        `;

        input.value = "";
        input.focus();
    }

    function startBrowserSpeech() {
        return new Promise((resolve, reject) => {
            const SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;
            if (!SpeechRecognition) {
                reject(new Error("Browser speech recognition is not supported."));
                return;
            }

            recognition = new SpeechRecognition();
            recognition.lang = WVP_DATA.browserLanguage || "vi-VN";
            recognition.interimResults = false;
            recognition.continuous = false;

            recognition.onstart = () => {
                setStatus("Listening with browser speech (" + recognition.lang + ")...");
                $("wvp-listen").disabled = true;
                $("wvp-stop").disabled = false;
            };

            recognition.onerror = event => reject(new Error(event.error || "Speech recognition error"));

            recognition.onresult = event => {
                const transcript = event.results[0][0].transcript;
                resolve(transcript);
            };

            recognition.onend = () => {
                $("wvp-listen").disabled = false;
                $("wvp-stop").disabled = true;
            };

            recognition.start();
        });
    }

    async function startWhisperSpeech() {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            throw new Error("Microphone access is not available. Use HTTPS and allow microphone permission.");
        }
        setStatus("Starting Whisper recorder...");
        const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
        audioChunks = [];

        let mimeType = "";
        const candidates = ["audio/mp4", "audio/webm;codecs=opus", "audio/webm", "audio/aac"];
        for (const type of candidates) {
            if (window.MediaRecorder && MediaRecorder.isTypeSupported && MediaRecorder.isTypeSupported(type)) {
                mimeType = type;
                break;
            }
        }

        mediaRecorder = mimeType ? new MediaRecorder(stream, { mimeType }) : new MediaRecorder(stream);

        return new Promise((resolve, reject) => {
            mediaRecorder.ondataavailable = e => {
                if (e.data.size > 0) audioChunks.push(e.data);
            };

            mediaRecorder.onerror = () => reject(new Error("Recording failed"));

            mediaRecorder.onstop = async () => {
                try {
                    stream.getTracks().forEach(track => track.stop());

                    const blob = new Blob(audioChunks, { type: mimeType });
                    const form = new FormData();
                    form.append("action", "wvp_transcribe");
                    form.append("nonce", WVP_DATA.nonce);
                    form.append("audio", blob, mimeType && mimeType.indexOf("mp4") !== -1 ? "audio.mp4" : "audio.webm");

                    setStatus("Transcribing with Whisper...");

                    const res = await fetch(WVP_DATA.ajaxUrl, {
                        method: "POST",
                        body: form
                    });

                    const json = await res.json();

                    if (!json.success) {
                        throw new Error(json.data && json.data.message ? json.data.message : "Whisper failed");
                    }

                    resolve(json.data.text || "");
                } catch (err) {
                    reject(err);
                }
            };

            mediaRecorder.start();
            setStatus("Recording for Whisper. Speak, then press Stop.");
            $("wvp-listen").disabled = true;
            $("wvp-stop").disabled = false;
        });
    }

    async function listen() {
        try {
            let transcript = "";

            if (WVP_DATA.speechEngine === "whisper") {
                try {
                    transcript = await startWhisperSpeech();
                } catch (err) {
                    if (WVP_DATA.browserFallback) {
                        setStatus("Whisper failed: " + err.message + ". Trying browser speech...");
                        transcript = await startBrowserSpeech();
                    } else {
                        throw err;
                    }
                }
            } else {
                transcript = await startBrowserSpeech();
            }

            $("wvp-command").value = transcript;
            setStatus("Transcript: " + transcript);
            processInput();
        } catch (err) {
            setStatus(err.message || "Speech failed.");
            $("wvp-listen").disabled = false;
            $("wvp-stop").disabled = true;
        }
    }

    function stopListening() {
        if (mediaRecorder && mediaRecorder.state !== "inactive") {
            mediaRecorder.stop();
            mediaRecorder = null;
        }

        if (recognition) {
            recognition.stop();
            recognition = null;
        }

        $("wvp-listen").disabled = false;
        $("wvp-stop").disabled = true;
    }

    function exportCsv() {
        const rows = [["SKU", "Product", "Qty", "Confidence"]];
        Object.values(pickList).forEach(item => {
            rows.push([item.sku, item.name, item.qty, item.confidence + "%"]);
        });

        const csv = rows.map(row => row.map(cell => `"${String(cell).replace(/"/g, '""')}"`).join(",")).join("\n");
        const blob = new Blob([csv], { type: "text/csv" });
        const url = URL.createObjectURL(blob);

        const a = document.createElement("a");
        a.href = url;
        a.download = "warehouse-pick-list.csv";
        document.body.appendChild(a);
        a.click();
        a.remove();

        URL.revokeObjectURL(url);
    }

    document.addEventListener("DOMContentLoaded", function () {
        if (!$("wvp-process")) return;

        if ($("wvp-engine-label")) {
            $("wvp-engine-label").textContent = (WVP_DATA.speechEngine === "whisper" ? "Whisper" : "Browser") + (WVP_DATA.speechEngine === "whisper" && WVP_DATA.browserFallback ? " + browser fallback" : "");
        }

        $("wvp-process").addEventListener("click", processInput);
        $("wvp-listen").addEventListener("click", listen);
        $("wvp-stop").addEventListener("click", stopListening);
        $("wvp-export").addEventListener("click", exportCsv);

        $("wvp-clear").addEventListener("click", function () {
            pickList = {};
            renderPickList();
            $("wvp-result").innerHTML = "";
        });

        $("wvp-command").addEventListener("keydown", function (e) {
            if (e.key === "Enter" && !e.shiftKey) {
                e.preventDefault();
                processInput();
            }
        });

        loadIndex();
    });
})();
