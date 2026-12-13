export function pdf(text){
  // Valid, inert one-page PDF, no active content or personal data.
  const stream='BT /F1 12 Tf 40 100 Td ('+text+') Tj ET\n'
  const objects=['<< /Type /Catalog /Pages 2 0 R >>','<< /Type /Pages /Kids [3 0 R] /Count 1 >>','<< /Type /Page /Parent 2 0 R /MediaBox [0 0 300 150] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>','<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>','<< /Length '+Buffer.byteLength(stream)+' >>\nstream\n'+stream+'endstream']
  let out='%PDF-1.4\n';const offsets=[0]
  for(let i=0;i<objects.length;i++){offsets.push(Buffer.byteLength(out));out+=(i+1)+' 0 obj\n'+objects[i]+'\nendobj\n'}
  const xref=Buffer.byteLength(out)
  out+='xref\n0 '+offsets.length+'\n0000000000 65535 f \n'
  for(const offset of offsets.slice(1))out+=String(offset).padStart(10,'0')+' 00000 n \n'
  out+='trailer\n<< /Size '+offsets.length+' /Root 1 0 R >>\nstartxref\n'+xref+'\n%%EOF\n'
  return Buffer.from(out)
}
export const rejectedPdf = () => pdf('POLYVERSAL_QA_SYNTHETIC_SIGNATURE_20261205')
export const cleanPdf = () => pdf('Synthetic QA contract - not a real agreement')
