import Foundation
import AppKit
import PDFKit
import CoreGraphics
import Darwin

struct Failure: Error { let message: String }
func fail(_ message: String) throws -> Never { throw Failure(message: message) }
func normalized(_ rect: CGRect, page: PDFPage) -> [Double] {
    let b = page.bounds(for: .cropBox)
    let x = (rect.minX-b.minX)/b.width, y = (b.maxY-rect.maxY)/b.height
    let w = rect.width/b.width, h = rect.height/b.height
    switch (page.rotation % 360 + 360) % 360 {
    case 90: return [1-y-h,x,h,w]
    case 180: return [1-x-w,1-y-h,w,h]
    case 270: return [y,1-x-w,h,w]
    default: return [x,y,w,h]
    }
}
func dimensions(_ page: PDFPage) -> CGSize {
    let b = page.bounds(for: .cropBox)
    return page.rotation % 180 == 0 ? b.size : CGSize(width:b.height,height:b.width)
}
func load(_ path: String) throws -> PDFDocument {
    guard let doc = PDFDocument(url: URL(fileURLWithPath:path)), !doc.isEncrypted, doc.pageCount > 0, doc.pageCount <= 30 else { try fail("Unsupported, encrypted or oversized PDF.") }
    let raw = try Data(contentsOf: URL(fileURLWithPath:path))
    let text = String(data:raw,encoding:.isoLatin1) ?? ""
    for token in ["/JavaScript","/JS ","/JS/","/Launch","/EmbeddedFile","/RichMedia","/XFA","/OpenAction","/AA ","/Sig "] {
        if text.contains(token) { try fail("Active content, signatures or dynamic forms are unsupported.") }
    }
    if let ref = CGPDFDocument(URL(fileURLWithPath:path) as CFURL), let catalog = ref.catalog {
        var action: CGPDFObjectRef? = nil
        if CGPDFDictionaryGetObject(catalog,"OpenAction",&action) || CGPDFDictionaryGetObject(catalog,"AA",&action) || CGPDFDictionaryGetObject(catalog,"Perms",&action) || CGPDFDictionaryGetObject(catalog,"Collection",&action) { try fail("Active document actions are unsupported.") }
        var names: CGPDFDictionaryRef? = nil
        if CGPDFDictionaryGetDictionary(catalog,"Names",&names), let names {
            if CGPDFDictionaryGetObject(names,"JavaScript",&action) || CGPDFDictionaryGetObject(names,"EmbeddedFiles",&action) { try fail("Embedded actions or files are unsupported.") }
        }
        var form: CGPDFDictionaryRef? = nil
        if CGPDFDictionaryGetDictionary(catalog,"AcroForm",&form),let form,CGPDFDictionaryGetObject(form,"XFA",&action) { try fail("Dynamic XFA forms are unsupported.") }
    }
    var pixels:Double=0
    for i in 0..<doc.pageCount {
        guard let page=doc.page(at:i) else {try fail("Malformed page.")}
        let size=dimensions(page)
        if size.width<10 || size.height<10 || size.width>1440 || size.height>1440 {try fail("Unsupported page dimensions.")}
        pixels += size.width*size.height*4
        if pixels>120000000 {try fail("PDF exceeds the raster processing budget.")}
        if let dictionary=page.pageRef?.dictionary {
            var object:CGPDFObjectRef?=nil
            if CGPDFDictionaryGetObject(dictionary,"AA",&object){try fail("Active page actions are unsupported.")}
            var annotations:CGPDFArrayRef?=nil
            if CGPDFDictionaryGetArray(dictionary,"Annots",&annotations),let annotations {
                for j in 0..<CGPDFArrayGetCount(annotations) {var a:CGPDFDictionaryRef?=nil;if CGPDFArrayGetDictionary(annotations,j,&a),let a {for key in ["A","AA","FS","RichMediaContent"]{if CGPDFDictionaryGetObject(a,key,&object){try fail("Active annotations or attachments are unsupported.")}}}}
            }
        }
        for a in page.annotations { if a.action != nil || a.widgetFieldType == .signature {try fail("Active annotations or signatures are unsupported.")} }
    }
    return doc
}
func inspect(_ doc: PDFDocument) -> [String:Any] {
    var pages:[[String:Any]]=[];var fields:[[String:Any]]=[]
    for i in 0..<doc.pageCount {let p=doc.page(at:i)!;let size=dimensions(p)
        pages.append(["page":i+1,"width":size.width,"height":size.height,"rotation":p.rotation,"text":String((p.string ?? "").prefix(12000))])
        for a in p.annotations where a.widgetFieldType == .text {
            fields.append(["page":i+1,"name":a.fieldName ?? "Unnamed field","value":a.widgetStringValue ?? "","rect":normalized(a.bounds,page:p)])
        }
    }
    return ["pages":pages,"fields":fields,"page_count":doc.pageCount,"text_available":pages.contains{!($0["text"] as! String).trimmingCharacters(in:.whitespacesAndNewlines).isEmpty}]
}
func raster(_ page: PDFPage) throws -> CGImage {
    let size=dimensions(page);let image=page.thumbnail(of:NSSize(width:size.width*2,height:size.height*2),for:.cropBox)
    var rect=CGRect(origin:.zero,size:image.size)
    guard let cg=image.cgImage(forProposedRect:&rect,context:nil,hints:nil) else {try fail("Page rasterization failed.")};return cg
}
func mapped(_ doc: PDFDocument, fields: [[String:Any]], output: String, draft: Bool) throws {
    guard let ctx=CGContext(URL(fileURLWithPath:output) as CFURL,mediaBox:nil,nil) else {try fail("PDF output failed.")}
    for i in 0..<doc.pageCount {
        let page=doc.page(at:i)!,size=dimensions(page);let source=try raster(page)
        guard let bitmap=CGContext(data:nil,width:source.width,height:source.height,bitsPerComponent:8,bytesPerRow:0,space:CGColorSpaceCreateDeviceRGB(),bitmapInfo:CGImageAlphaInfo.noneSkipLast.rawValue) else {try fail("Raster allocation failed.")}
        bitmap.draw(source,in:CGRect(x:0,y:0,width:source.width,height:source.height))
        let current=fields.filter{($0["page"] as? Int)==i+1}
        // Delete the designated source pixels before embedding the new flattened background.
        for f in current {let r=f["rect"] as! [Double];bitmap.setFillColor(NSColor.white.cgColor);bitmap.fill(CGRect(x:r[0]*Double(source.width),y:(1-r[1]-r[3])*Double(source.height),width:r[2]*Double(source.width),height:r[3]*Double(source.height)))}
        guard let background=bitmap.makeImage() else {try fail("Raster flattening failed.")}
        var mediaBox=CGRect(origin:.zero,size:size)
        let mediaData=NSData(bytes:&mediaBox,length:MemoryLayout<CGRect>.size)
        ctx.beginPDFPage([kCGPDFContextMediaBox as String:mediaData] as CFDictionary)
        ctx.draw(background,in:CGRect(origin:.zero,size:size))
        NSGraphicsContext.saveGraphicsState();NSGraphicsContext.current=NSGraphicsContext(cgContext:ctx,flipped:false)
        if draft {ctx.saveGState();ctx.translateBy(x:size.width/2,y:size.height/2);ctx.rotate(by:.pi/6);NSAttributedString(string:"DRAFT",attributes:[.font:NSFont.boldSystemFont(ofSize:64),.foregroundColor:NSColor.black.withAlphaComponent(0.08)]).draw(at:CGPoint(x:-110,y:0));ctx.restoreGState()}
        for f in current {
            let r=f["rect"] as! [Double];let box=CGRect(x:r[0]*size.width,y:(1-r[1]-r[3])*size.height,width:r[2]*size.width,height:r[3]*size.height).insetBy(dx:1,dy:1)
            let value=f["value"] as? String ?? "";var fontSize=f["font_size"] as? Double ?? 12
            let fontName=f["font"] as? String ?? "Helvetica";let style=NSMutableParagraphStyle();style.alignment=(f["align"] as? String)=="right" ? .right : ((f["align"] as? String)=="center" ? .center : .left)
            let hex=(f["color"] as? String ?? "#000000").dropFirst();let rgb=UInt32(hex,radix:16) ?? 0;let color=NSColor(srgbRed:Double((rgb>>16)&255)/255,green:Double((rgb>>8)&255)/255,blue:Double(rgb&255)/255,alpha:1)
            var text:NSAttributedString
            while true {
                text=NSAttributedString(string:value,attributes:[.font:NSFont(name:fontName,size:fontSize) ?? NSFont.systemFont(ofSize:fontSize),.foregroundColor:color,.paragraphStyle:style])
                let bounds=text.boundingRect(with:CGSize(width:(f["multiline"] as? Bool == false ? 10000 : box.width),height:10000),options:[.usesLineFragmentOrigin,.usesFontLeading])
                if bounds.height<=box.height && bounds.width<=box.width {break}
                if f["fit"] as? Bool == true && fontSize>6 {fontSize-=0.5;continue}
                try fail("Replacement text overflows a mapped region. Resize it or enable fit text.")
            }
            text.draw(with:box,options:[.usesLineFragmentOrigin,.usesFontLeading])
        }
        NSGraphicsContext.restoreGraphicsState();ctx.endPDFPage()
    }
    ctx.closePDF()
}
var cpuLimit=rlimit(rlim_cur:25,rlim_max:25)
setrlimit(RLIMIT_CPU,&cpuLimit)
var fileLimit=rlimit(rlim_cur:104857600,rlim_max:104857600)
setrlimit(RLIMIT_FSIZE,&fileLimit)
do {
    let data=FileHandle.standardInput.readDataToEndOfFile();guard let input=try JSONSerialization.jsonObject(with:data) as? [String:Any],let command=input["command"] as? String,let path=input["input"] as? String else {try fail("Invalid processing request.")}
    let doc=try load(path)
    if command=="inspect" {let out=inspect(doc);FileHandle.standardOutput.write(try JSONSerialization.data(withJSONObject:out))}
    else if command=="preview" {let index=(input["page"] as? Int ?? 1)-1;guard index>=0,index<doc.pageCount else {try fail("Unknown page.")};let image=try raster(doc.page(at:index)!);let png=NSBitmapImageRep(cgImage:image).representation(using:.png,properties:[:])!;try png.write(to:URL(fileURLWithPath:input["output"] as! String));print("{}")}
    else if command=="map" {try mapped(doc,fields:input["fields"] as? [[String:Any]] ?? [],output:input["output"] as! String,draft:input["draft"] as? Bool ?? false);print("{}")}
    else {try fail("Unknown PDF operation.")}
} catch {FileHandle.standardError.write(Data("Unsupported PDF processing request.\n".utf8));if let f=error as? Failure {FileHandle.standardOutput.write(Data(("{\"error\":"+String(data:try! JSONSerialization.data(withJSONObject:f.message,options:.fragmentsAllowed),encoding:.utf8)!+"}").utf8))};exit(1)}
