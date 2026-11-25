const semesterOptions = document.querySelectorAll('input[name="semester"]');
const subjectSelect = document.getElementById("subject");
const noSubjectsMessage = document.getElementById("no_subjects_message");

function filterSubjects(semesterId) {
    let visibleSubjects = 0;
    Array.from(subjectSelect.options).forEach(function(subject) {
        if (subject.value === "") {
            subject.hidden = false;
            return;
        }
        const visible = subject.dataset.semester === semesterId;
        subject.hidden = !visible;
        subject.disabled = !visible;
        if (visible) visibleSubjects++;
    });
    subjectSelect.value = "";
    subjectSelect.disabled = visibleSubjects === 0;
    noSubjectsMessage.hidden = visibleSubjects !== 0;
}

semesterOptions.forEach(function(option) {
    option.addEventListener("change", function() {
        filterSubjects(option.value);
    });
});

const fileUpload = document.getElementById("file-upload");
const ocrStatus = document.getElementById("ocr_status");
const ocrResult = document.getElementById("ocr_result");
const submitPetition = document.querySelector(".submit_petition");
const selectedSubject = document.getElementById("selected_subject");
const enteredGrade = document.getElementById("entered_grade");
const detectedSubject = document.getElementById("detected_subject");
const detectedGrade = document.getElementById("detected_grade");
const verificationText = document.getElementById("verification_text");
const MAX_FILE_SIZE = 5 * 1024 * 1024;
let ocrWorkerPromise = null;

function setOcrStatus(title, message, tone = "neutral") {
    ocrStatus.querySelector("strong").textContent = title;
    ocrStatus.querySelector("span").textContent = message;
    ocrStatus.dataset.tone = tone;
}

function normalize(value) {
    return String(value || "").toUpperCase().replace(/[^A-Z0-9]+/g, "");
}

function lineContainsSubject(line, wantedCode, wantedName) {
    const tokens = String(line || "").toUpperCase().match(/[A-Z0-9.]+/g) || [];
    const normalizedTokens = tokens.map(normalize);
    for (let start = 0; start < normalizedTokens.length; start++) {
        let combined = "";
        for (let end = start; end < Math.min(normalizedTokens.length, start + 3); end++) {
            combined += normalizedTokens[end];
            if (wantedCode && combined === wantedCode) return true;
        }
    }
    return wantedName.length > 5 && normalize(line).includes(wantedName);
}

function selectedDetails() {
    const option = subjectSelect.options[subjectSelect.selectedIndex];
    return {
        code: option?.dataset.subjectCode || "",
        name: option?.dataset.subjectName || "",
        label: option?.value ? `${option.dataset.subjectCode} - ${option.dataset.subjectName}` : "-"
    };
}

function refreshSelectedValues() {
    const subject = selectedDetails();
    const grade = document.querySelector('input[name="grade"]:checked')?.value || "-";
    selectedSubject.textContent = subject.label;
    enteredGrade.textContent = grade;
}

function imageFromFile(file) {
    return new Promise((resolve, reject) => {
        const image = new Image();
        image.onload = () => resolve(image);
        image.onerror = () => reject(new Error("Unable to read image."));
        image.src = URL.createObjectURL(file);
    });
}

function canvasFromImage(image) {
    const maxWidth = 1800;
    const scale = Math.min(1, maxWidth / image.naturalWidth);
    const canvas = document.createElement("canvas");
    canvas.width = Math.max(1, Math.round(image.naturalWidth * scale));
    canvas.height = Math.max(1, Math.round(image.naturalHeight * scale));
    canvas.getContext("2d", { willReadFrequently: true }).drawImage(image, 0, 0, canvas.width, canvas.height);
    return canvas;
}

function qualityScore(canvas) {
    const context = canvas.getContext("2d", { willReadFrequently: true });
    const sample = context.getImageData(0, 0, canvas.width, canvas.height);
    const gray = new Uint8Array(canvas.width * canvas.height);
    let total = 0;
    for (let i = 0, p = 0; i < sample.data.length; i += 4, p++) {
        gray[p] = Math.round(sample.data[i] * .299 + sample.data[i + 1] * .587 + sample.data[i + 2] * .114);
        total += gray[p];
    }
    let edgeTotal = 0;
    let edgeSquared = 0;
    let edgeCount = 0;
    for (let y = 1; y < canvas.height - 1; y++) {
        for (let x = 1; x < canvas.width - 1; x++) {
            const p = y * canvas.width + x;
            const laplacian = gray[p - 1] + gray[p + 1] + gray[p - canvas.width] + gray[p + canvas.width] - 4 * gray[p];
            edgeTotal += laplacian;
            edgeSquared += laplacian * laplacian;
            edgeCount++;
        }
    }
    const variance = Math.max(0, edgeSquared / Math.max(1, edgeCount) - Math.pow(edgeTotal / Math.max(1, edgeCount), 2));
    return { width: canvas.width, height: canvas.height, brightness: total / Math.max(1, gray.length), variance };
}

function qualityError(score) {
    if (score.width < 700 || score.height < 500) return "The document resolution is too low. Upload a clearer scan or photo.";
    if (score.brightness < 35 || score.brightness > 245) return "The document lighting is not readable. Upload a clearer image.";
    if (score.variance < 18) return "The document appears blurry. Upload a sharper grade document.";
    return "";
}

async function renderPdf(file) {
    if (!window.pdfjsLib) throw new Error("PDF reader is unavailable.");
    window.pdfjsLib.GlobalWorkerOptions.workerSrc = "https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js";
    const pdf = await window.pdfjsLib.getDocument({ data: await file.arrayBuffer() }).promise;
    const pages = [];
    for (let pageNumber = 1; pageNumber <= Math.min(pdf.numPages, 3); pageNumber++) {
        const page = await pdf.getPage(pageNumber);
        const viewport = page.getViewport({ scale: 1.6 });
        const canvas = document.createElement("canvas");
        canvas.width = Math.ceil(viewport.width);
        canvas.height = Math.ceil(viewport.height);
        await page.render({ canvasContext: canvas.getContext("2d"), viewport }).promise;
        pages.push(canvas);
    }
    return pages;
}

async function getOcrWorker() {
    if (!window.Tesseract) throw new Error("OCR library is unavailable.");
    if (!ocrWorkerPromise) {
        ocrWorkerPromise = Tesseract.createWorker("eng", 1, {
            logger: info => {
                if (info.status === "recognizing text") setOcrStatus("Scanning Document", `Reading document (${Math.round((info.progress || 0) * 100)}%).`);
            }
        });
    }
    return ocrWorkerPromise;
}

function extractMatch(text) {
    const subject = selectedDetails();
    const wantedCode = normalize(subject.code);
    const wantedName = normalize(subject.name);
    const lines = text.toUpperCase().split(/\r?\n/).map(line => line.trim()).filter(Boolean);
    const subjectLineIndex = lines.findIndex(line => lineContainsSubject(line, wantedCode, wantedName));
    const nearby = subjectLineIndex >= 0 ? lines.slice(Math.max(0, subjectLineIndex - 1), subjectLineIndex + 2).join(" ") : "";
    const gradePattern = /\b(5[.,]0{1,2}|4[.,]0{1,2}|INC|DRP)\b/;
    // Only accept a grade from the selected subject row or its immediately adjacent OCR line.
    // A grade appearing elsewhere in a multi-subject document is not sufficient evidence.
    const gradeMatch = subjectLineIndex >= 0 ? nearby.match(gradePattern) : null;
    const rawGrade = gradeMatch ? gradeMatch[1].replace(",", ".") : "";
    const grade = rawGrade === "5.0" ? "5.00" : rawGrade === "4.0" ? "4.00" : rawGrade;
    return { subjectFound: subjectLineIndex >= 0, grade, subjectText: subjectLineIndex >= 0 ? lines[subjectLineIndex] : "" };
}

async function processDocument(file) {
    const canvases = file.type === "application/pdf" ? await renderPdf(file) : [canvasFromImage(await imageFromFile(file))];
    const qualityProblems = canvases.map(qualityScore).map(qualityError).filter(Boolean);
    if (qualityProblems.length) throw new Error(qualityProblems[0]);
    const worker = await getOcrWorker();
    let text = "";
    for (const canvas of canvases) text += `\n${(await worker.recognize(canvas)).data.text}`;
    return extractMatch(text);
}

document.querySelectorAll('input[name="grade"], #subject').forEach(input => input.addEventListener("change", () => {
    refreshSelectedValues();
    if (fileUpload.files.length) {
        setOcrStatus("Awaiting Upload", "The subject or grade changed. Upload the document again for a new check.");
        detectedSubject.textContent = "-";
        detectedGrade.textContent = "-";
        verificationText.textContent = "Select the document again to verify the new combination.";
        submitPetition.disabled = true;
    }
}));
refreshSelectedValues();
submitPetition.disabled = true;

fileUpload.addEventListener("change", async function() {
    if (this.files.length === 0) {
        submitPetition.disabled = true;
        return;
    }
    refreshSelectedValues();
    const selectedGrade = document.querySelector('input[name="grade"]:checked');
    if (!subjectSelect.value || !selectedGrade) {
        alert("Select the subject and grade first.");
        this.value = "";
        return;
    }
    const file = this.files[0];
    if (file.size > MAX_FILE_SIZE || !["application/pdf", "image/jpeg", "image/png"].includes(file.type)) {
        setOcrStatus("Unable to Read Document", "Only PDF, JPG, or PNG files up to 5 MB are allowed.", "error");
        submitPetition.disabled = true;
        return;
    }
    setOcrStatus("Checking Image Quality", "Checking resolution, brightness, and sharpness.");
    ocrResult.classList.add("show");
    detectedSubject.textContent = "Checking...";
    detectedGrade.textContent = "Checking...";
    verificationText.textContent = "OCR verification is in progress.";
    submitPetition.disabled = true;
    try {
        const result = await processDocument(file);
        detectedSubject.textContent = result.subjectText || "Not detected";
        detectedGrade.textContent = result.grade || "Not detected";
        const expectedGrade = selectedGrade.value;
        if (!result.subjectFound) {
            setOcrStatus("Manual Review Required", "The selected subject could not be located reliably.", "warning");
            verificationText.textContent = "Unable to confirm the subject automatically. Staff review is required.";
            submitPetition.disabled = false;
        } else if (!result.grade) {
            setOcrStatus("Unable to Read Document", "A grade could not be read beside the selected subject.", "error");
            verificationText.textContent = "Upload a clearer document or request manual review.";
        } else if (result.grade !== expectedGrade) {
            setOcrStatus("Grade Mismatch", `Detected ${result.grade}, but you selected ${expectedGrade}.`, "error");
            verificationText.textContent = "Correct the selected grade or upload the correct document.";
        } else {
            setOcrStatus("Verification Successful", "The selected subject and grade matched the document.", "success");
            verificationText.textContent = "Matched. Final verification remains with staff.";
            submitPetition.disabled = false;
        }
    } catch (error) {
        const message = error.message || "The document could not be processed.";
        setOcrStatus(message.includes("blurry") || message.includes("resolution") ? "Blurry Image Detected" : "Manual Review Required", message, "error");
        verificationText.textContent = "OCR could not complete. Staff may review the uploaded document.";
        submitPetition.disabled = false;
    }
});
