document.addEventListener('DOMContentLoaded',()=>{
  const size=document.querySelector('#certRecordPageSize'),exportButton=document.querySelector('#certExportAll');
  if(!size||!exportButton)return;
  size.addEventListener('change',()=>certLoadAll(1));
  exportButton.addEventListener('click',async()=>{
    exportButton.disabled=true;
    const label=exportButton.textContent;exportButton.textContent='Exporting…';
    try{
      const params=new URLSearchParams({action:'list',export:'1',status:window.certReportFilter||'ALL',asset_scope:document.querySelector('#certRecordScope')?.value||'ALL',q:document.querySelector('#certRecordSearch')?.value.trim()||''});
      const data=await certApi('api/certificates.php?'+params);
      const rows=data.certificates||[];
      const fields=[['Asset','registration_snapshot'],['Asset type','asset_scope'],['Certificate','display_name'],['Expiry','expiry_date'],['Status','status'],['Submitted by','submitted_by'],['Submitted at','submitted_at'],['Approved at','approved_at'],['Reviewed by','reviewed_by'],['Reason','decline_reason']];
      const quote=value=>{let s=String(value??'');if(/^\s*[=+\-@]/.test(s))s="'"+s;return '"'+s.replace(/"/g,'""')+'"'};
      const csv='\ufeff'+[fields.map(([label])=>quote(label)).join(','),...rows.map(row=>fields.map(([,key])=>quote(row[key])).join(','))].join('\r\n');
      const url=URL.createObjectURL(new Blob([csv],{type:'text/csv;charset=utf-8'})),link=document.createElement('a');
      link.href=url;link.download='fleetdesk-certificates-'+new Date().toISOString().slice(0,10)+'.csv';document.body.append(link);link.click();link.remove();setTimeout(()=>URL.revokeObjectURL(url),1000);
    }catch(error){if(typeof certToastError==='function')certToastError(error.message);else alert(error.message||'Could not export certificates.')}
    finally{exportButton.disabled=false;exportButton.textContent=label}
  });
});
