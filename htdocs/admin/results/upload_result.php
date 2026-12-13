<?php
error_reporting(E_ALL);ini_set('display_errors',1);if(session_status()==PHP_SESSION_NONE)session_start();if(!isset($_SESSION['admin_id'])){header('Location:../login.php');exit;}require_once('../../config.php');
$groups=$conn->query("SELECT result_name,COUNT(*) total,MAX(COALESCE(is_live,0)) is_live FROM results WHERE result_name IS NOT NULL AND result_name<>'' GROUP BY result_name ORDER BY MAX(id) DESC LIMIT 12")->fetchAll(PDO::FETCH_ASSOC);
?>
<!doctype html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Create Result</title><link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"><link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css"><link rel="stylesheet" href="premium.css"></head><body><main class="container-page">
<div class="hero"><h1><i class="fa-solid fa-file-circle-plus me-2"></i>Create Result</h1><p>Create one result publication and add multiple students. Every new submission stays private until you publish it.</p></div>

<form method="post" action="save_result.php" enctype="multipart/form-data" id="resultForm">
<div class="card-premium mb-4"><div class="card-body">
<div class="section-title fs-5 mb-3">1. Result Publication</div>
<div class="row g-3">
<div class="col-12 col-lg-6"><label class="form-label">Result Name *</label><input name="result_name" class="form-control form-control-lg" placeholder="e.g. Annual Examination 2026" required></div>
<div class="col-12 col-lg-3"><label class="form-label">Exam Name *</label><input name="exam_name" class="form-control" placeholder="e.g. Final Exam" required></div>
<div class="col-12 col-lg-3"><label class="form-label">Total Marks *</label><input type="number" step="0.01" min="0.01" name="total_marks" id="total_marks" class="form-control" placeholder="500" required></div>
</div>
<div class="notice mt-3"><i class="fa fa-shield-halved me-2"></i><strong>Private by default:</strong> saving this form creates a <span class="badge-soft badge-pending">PENDING</span> result. Students will see nothing until you publish the complete Result Name.</div>
</div></div>

<div class="card-premium mb-4"><div class="card-body">
<div class="section-title fs-5 mb-3">2. Add Students</div>

<div class="row g-3">
<div class="col-12 col-md-4">
<label class="form-label">Class</label>
<select id="class" class="form-select">
<option value="">Select Class</option>
<option value="all">All Classes</option>
<?php for($i=1;$i<=10;$i++):?>
<option value="<?php echo $i;?>">Class <?php echo $i;?></option>
<?php endfor;?>
</select>
</div>

<div class="col-12 col-md-8">
<label class="form-label">Search</label>
<input id="search" type="text" class="form-control" placeholder="Student name, father name or admission number">
</div>
</div>

<div id="studentList" class="student-list mt-3"></div>
</div></div>

<div class="card-premium"><div class="card-body">
<div class="d-flex justify-content-between align-items-center gap-2 mb-3">
<div><div class="section-title fs-5">3. Enter Student Results</div><div class="mini-meta">Selected students: <strong id="count">0</strong></div></div>
<button type="button" id="clearBtn" class="btn btn-outline-danger"><i class="fa fa-xmark me-1"></i> Clear</button>
</div>

<div id="selectedStudents">
<div class="empty py-4"><i class="fa fa-user-plus fa-2x mb-2"></i><div>Search a class and tap students to add them.</div></div>
</div>
</div></div>

<div class="sticky-actions mt-3">
<div class="d-flex flex-column flex-md-row gap-2">
<button class="btn btn-primary btn-lg flex-fill" type="submit"><i class="fa fa-lock me-1"></i> Save All as Pending</button>
<a href="index.php" class="btn btn-outline-secondary btn-lg">Cancel</a>
</div>
</div>
</form>

<?php if($groups):?>
<div class="card-premium mt-4"><div class="card-body">
<div class="section-title mb-3">Recent Result Groups</div>
<div class="row g-2">
<?php foreach($groups as $g):?>
<div class="col-12 col-md-6">
<div class="border rounded-4 p-3 d-flex justify-content-between align-items-center">
<div><strong><?php echo htmlspecialchars($g['result_name']);?></strong><div class="mini-meta"><?php echo (int)$g['total'];?> students</div></div>
<?php if($g['is_live']):?><span class="badge-soft badge-live">LIVE</span><?php else:?><span class="badge-soft badge-pending">PENDING</span><?php endif;?>
</div>
</div>
<?php endforeach;?>
</div>
</div></div>
<?php endif;?>

</main>

<script>
const cls=document.getElementById('class'),
search=document.getElementById('search'),
list=document.getElementById('studentList'),
selected=new Map();

let timer;

function loadStudents(){
    clearTimeout(timer);

    timer=setTimeout(async ()=>{
        if(!cls.value){
            list.style.display='none';
            list.innerHTML='';
            return;
        }

        try{
            const q=encodeURIComponent(search.value);

            /* All Classes: existing search_student.php is called separately
               for Class 1 to 10, so no backend change is required. */
            if(cls.value==='all'){
                const requests=[];

                for(let c=1;c<=10;c++){
                    requests.push(
                        fetch('search_student.php?class='+c+'&search='+q)
                            .then(r=>r.text())
                    );
                }

                const results=await Promise.all(requests);
                const html=results.join('');

                list.innerHTML=html;
                list.style.display=html.trim()?'block':'none';
                return;
            }

            const h=await fetch(
                'search_student.php?class='+encodeURIComponent(cls.value)+'&search='+q
            ).then(r=>r.text());

            list.innerHTML=h;
            list.style.display=h.trim()?'block':'none';

        }catch(err){
            console.error(err);
            list.innerHTML='';
            list.style.display='none';
        }

    },180);
}

cls.onchange=loadStudents;
search.oninput=loadStudents;

list.addEventListener('click',e=>{
    let item=e.target.closest('.student-item');
    if(!item)return;

    let id=item.dataset.id;

    if(!selected.has(id)){
        selected.set(id,{
            id,
            name:item.dataset.name||'Student',
            father:item.dataset.father||'',
            admission:item.dataset.admission||''
        });
    }

    render();
});

document.getElementById('clearBtn').onclick=()=>{
    selected.clear();
    render();
};

function render(){
    document.getElementById('count').textContent=selected.size;

    let box=document.getElementById('selectedStudents');
    box.innerHTML='';

    if(!selected.size){
        box.innerHTML='<div class="empty py-4"><i class="fa fa-user-plus fa-2x mb-2"></i><div>Search a class and tap students to add them.</div></div>';
        return;
    }

    let i=0;

    selected.forEach(s=>{
        let d=document.createElement('div');
        d.className='selected-row';

        d.innerHTML=`
        <input type="hidden" name="students[${i}][id]" value="${s.id}">

        <div class="d-flex justify-content-between align-items-start gap-2 mb-3">
            <div>
                <strong>${esc(s.name)}</strong>
                <div class="mini-meta">${esc(s.father)} · ${esc(s.admission)}</div>
            </div>

            <button type="button" class="btn btn-sm btn-outline-danger remove">
                <i class="fa fa-trash"></i>
            </button>
        </div>

        <div class="row g-2">
            <div class="col-6 col-md-3">
                <label class="form-label">Obtained Marks</label>
                <input type="number" step="0.01" min="0" name="students[${i}][marks]" class="form-control marks" required>
            </div>

            <div class="col-6 col-md-3">
                <label class="form-label">Percentage</label>
                <input name="students[${i}][percentage]" class="form-control percentage" readonly>
            </div>

            <div class="col-6 col-md-3">
                <label class="form-label">Result</label>
                <input name="students[${i}][result_status]" class="form-control result_status" readonly>
            </div>

            <div class="col-6 col-md-3">
                <label class="form-label">Rank</label>
                <input type="number" min="1" name="students[${i}][rank_position]" class="form-control">
            </div>

            <div class="col-12">
                <label class="form-label">Answer Copy PDF (optional)</label>
                <input type="file" name="answer_copy[${s.id}]" class="form-control" accept="application/pdf,.pdf">
            </div>

            <div class="col-12">
                <label class="form-label">Remarks</label>
                <textarea name="students[${i}][remarks]" class="form-control" rows="2" placeholder="Optional remarks"></textarea>
            </div>
        </div>
        `;

        d.querySelector('.remove').onclick=()=>{
            selected.delete(s.id);
            render();
        };

        let m=d.querySelector('.marks');
        m.oninput=()=>calcRow(d);

        box.appendChild(d);
        i++;
    });
}

function calcRow(d){
    let t=parseFloat(document.getElementById('total_marks').value)||0,
        m=parseFloat(d.querySelector('.marks').value)||0,
        p=d.querySelector('.percentage'),
        st=d.querySelector('.result_status');

    if(t>0){
        let x=(m/t)*100;
        p.value=x.toFixed(2);
        st.value=x>=33?'PASS':'FAIL';
    }else{
        p.value='';
        st.value='';
    }
}

document.getElementById('total_marks').oninput=()=>{
    document.querySelectorAll('.selected-row').forEach(calcRow);
};

document.getElementById('resultForm').onsubmit=e=>{
    if(!selected.size){
        e.preventDefault();
        alert('Please add at least one student.');
    }
};

function esc(x){
    return String(x||'').replace(/[&<>"']/g,c=>({
        '&':'&amp;',
        '<':'&lt;',
        '>':'&gt;',
        '"':'&quot;',
        "'":'&#039;'
    }[c]));
}
</script>

</body></html>

