const addEmployeeButton = document.querySelector(".add_user_button");
function appPath(path) { return (document.querySelector('meta[name="app-base"]')?.content || '') + path; }
const employeeModal = document.getElementById("employeeModal");
const closeEmployeeModal = document.getElementById("closeEmployeeModal");
const cancelEmployeeModal = document.getElementById("cancelEmployeeModal");
const employeeForm = employeeModal.querySelector("form");
const employeePassword = document.getElementById("employeePassword");
const employeeConfirmPassword = document.getElementById("employeeConfirmPassword");

addEmployeeButton.addEventListener("click", function() {
    employeeModal.classList.add("show");
});

closeEmployeeModal.addEventListener("click", function() {
    employeeModal.classList.remove("show");
});

cancelEmployeeModal.addEventListener("click", function() {
    employeeModal.classList.remove("show");
});

employeeModal.addEventListener("click", function(event) {
    if (event.target === employeeModal) {
        employeeModal.classList.remove("show");
    }
});

employeeForm.addEventListener("submit", function(event) {
    if (employeePassword.value !== employeeConfirmPassword.value) {
        event.preventDefault();
        employeeConfirmPassword.setCustomValidity("Passwords do not match.");
        employeeConfirmPassword.reportValidity();
        return;
    }
    employeeConfirmPassword.setCustomValidity("");
});

employeeConfirmPassword.addEventListener("input", function() {
    employeeConfirmPassword.setCustomValidity(
        employeePassword.value === employeeConfirmPassword.value ? "" : "Passwords do not match."
    );
});
