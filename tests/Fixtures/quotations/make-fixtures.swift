import Foundation
import AppKit
import PDFKit
import CoreGraphics
let dir=CommandLine.arguments[1]
func basic(_ text:String)->PDFDocument {
 let data=NSMutableData();var box=CGRect(x:0,y:0,width:595,height:842);let consumer=CGDataConsumer(data:data)!;let context=CGContext(consumer:consumer,mediaBox:&box,nil)!
 context.beginPDFPage(nil);NSGraphicsContext.saveGraphicsState();NSGraphicsContext.current=NSGraphicsContext(cgContext:context,flipped:false)
 NSAttributedString(string:text,attributes:[.font:NSFont.systemFont(ofSize:18)]).draw(at:CGPoint(x:40,y:700));NSGraphicsContext.restoreGraphicsState();context.endPDFPage();context.closePDF();return PDFDocument(data:data as Data)!
}
let text=basic("Client: PRIOR_PRIVATE_CLIENT_TOKEN\nTotal: INR 123.45\nEvent date: 2026-12-12")
text.insert(basic("Second page synthetic terms").page(at:0)!,at:1);text.write(to:URL(fileURLWithPath:dir+"/text-multipage.pdf"))
let form=basic("Synthetic fillable quotation");let field=PDFAnnotation(bounds:CGRect(x:40,y:600,width:300,height:40),forType:.widget,withProperties:nil);field.widgetFieldType = .text;field.fieldName="client_name";field.widgetStringValue="OLD_FORM_CLIENT";form.page(at:0)!.addAnnotation(field);form.write(to:URL(fileURLWithPath:dir+"/fillable.pdf"))
let rotated=basic("ROTATED_PRIVATE_TOKEN");rotated.page(at:0)!.rotation=90;rotated.write(to:URL(fileURLWithPath:dir+"/rotated.pdf"))
let scan=PDFDocument();let image=NSImage(size:NSSize(width:595,height:842));image.lockFocus();NSColor.white.setFill();CGRect(x:0,y:0,width:595,height:842).fill();NSAttributedString(string:"SCANNED_PRIVATE_TOKEN",attributes:[.font:NSFont.systemFont(ofSize:18)]).draw(at:CGPoint(x:40,y:700));image.unlockFocus();scan.insert(PDFPage(image:image)!,at:0);scan.write(to:URL(fileURLWithPath:dir+"/scanned.pdf"))
let active=basic("Synthetic active link");let link=PDFAnnotation(bounds:CGRect(x:40,y:600,width:300,height:40),forType:.link,withProperties:nil);link.action=PDFActionURL(url:URL(string:"https://example.test")!);active.page(at:0)!.addAnnotation(link);active.write(to:URL(fileURLWithPath:dir+"/active.pdf"))
let encrypted=basic("Synthetic encrypted document");encrypted.write(to:URL(fileURLWithPath:dir+"/encrypted.pdf"),withOptions:[.userPasswordOption:"synthetic-password",.ownerPasswordOption:"synthetic-owner"])
let signed=basic("Synthetic unsupported signature field");let signature=PDFAnnotation(bounds:CGRect(x:40,y:500,width:100,height:40),forType:.widget,withProperties:nil);signature.widgetFieldType = .signature;signature.fieldName="signature";signed.page(at:0)!.addAnnotation(signature);signed.write(to:URL(fileURLWithPath:dir+"/signature.pdf"))
try Data("%PDF-1.7\nmalformed synthetic document".utf8).write(to:URL(fileURLWithPath:dir+"/malformed.pdf"))
