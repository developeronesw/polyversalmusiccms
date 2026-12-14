export type WebsiteImage={id:number,filename:string}
export type HomeBlock={type:'html'|'image'|'heading'|'paragraph'|'banner',text:string,height?:number,image_id?:number|null,placement:'hero'|'releases'|'discovery'|'pass',enabled:boolean}
