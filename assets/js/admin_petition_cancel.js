document.addEventListener("DOMContentLoaded", function () {
    const modal = document.getElementById("cancelPetitionModal");
    if (!modal) return;
    const form = document.getElementById("cancelPetitionForm");
    const reason = document.getElementById("cancelReason");
    const close = function () { modal.hidden = true; reason.value = ""; };
    document.querySelectorAll(".js_cancel_petition").forEach(function (button) {
        button.addEventListener("click", function () {
            form.elements.petition_id.value = button.dataset.petitionId;
            document.getElementById("cancelReference").textContent = button.dataset.reference;
            document.getElementById("cancelSubject").textContent = button.dataset.subject;
            document.getElementById("cancelAffected").textContent = button.dataset.affected;
            modal.hidden = false; reason.focus();
        });
    });
    modal.querySelectorAll(".js_cancel_close").forEach(function (button) { button.addEventListener("click", close); });
    modal.addEventListener("click", function (event) { if (event.target === modal) close(); });
    document.addEventListener("keydown", function (event) { if (event.key === "Escape" && !modal.hidden) close(); });
});
