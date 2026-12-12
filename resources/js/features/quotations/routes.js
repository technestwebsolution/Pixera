export function quotationPath(path){
    return /^\/quotations(?:\/(?:new|import|templates(?:\/(?:new|[0-9a-f-]{36}\/edit))?|[0-9a-f-]{36}(?:\/edit)?))?(?:\?[^#]*)?$/.test(path||'');
}
