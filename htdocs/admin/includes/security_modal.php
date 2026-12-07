<!-- Security Modal -->

<div class="modal fade" id="securityModal" tabindex="-1">

<div class="modal-dialog modal-dialog-centered">

<div class="modal-content">

<div class="modal-header bg-danger text-white">

<h5 class="modal-title">

<i class="fa-solid fa-lock"></i>

Admin Verification

</h5>

<button
type="button"
class="btn-close btn-close-white"
data-bs-dismiss="modal">
</button>

</div>

<div class="modal-body">

<input
type="hidden"
id="actionURL">

<label class="form-label">

Admin Password

</label>

<input
type="password"
id="adminPassword"
class="form-control"
placeholder="Enter Admin Password">

<div
id="passwordError"
class="text-danger mt-2"></div>

</div>

<div class="modal-footer">

<button
class="btn btn-secondary"
data-bs-dismiss="modal">

Cancel

</button>

<button
class="btn btn-danger"
onclick="verifyPassword()">

Verify

</button>

</div>

</div>

</div>

</div>

<script>

function openSecurityModal(url){

document.getElementById("actionURL").value=url;

document.getElementById("adminPassword").value="";

document.getElementById("passwordError").innerHTML="";

new bootstrap.Modal(document.getElementById("securityModal")).show();

}

function verifyPassword(){

let password=document.getElementById("adminPassword").value;

let url=document.getElementById("actionURL").value;

fetch("/admin/security/verify.php",{

method:"POST",

headers:{
"Content-Type":"application/x-www-form-urlencoded"
},

body:"password="+encodeURIComponent(password)

})

.then(async function(response){

const text=await response.text();

let data;

try{ data=JSON.parse(text); }catch(e){ throw new Error(text || ('HTTP '+response.status)); }

return data;

})

.then(function(data){

if(data.status==="success"){

window.location=url;

}else{

document.getElementById("passwordError").innerHTML=data.message;

}

})

.catch(function(error){

document.getElementById("passwordError").innerHTML=error.message || "Server Error. Please try again.";

});

}

</script>