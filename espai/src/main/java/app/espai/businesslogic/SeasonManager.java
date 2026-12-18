/*
 * Click nbfs://nbhost/SystemFileSystem/Templates/Licenses/license-default.txt to change this license
 * Click nbfs://nbhost/SystemFileSystem/Templates/Classes/Class.java to edit this template
 */
package app.espai.businesslogic;

import app.espai.dao.EventSerials;
import app.espai.dao.MailTemplates;
import app.espai.dao.SeasonPriceTemplates;
import app.espai.dao.Seasons;
import app.espai.filter.EventSerialFilter;
import app.espai.filter.MailTemplateFilter;
import app.espai.filter.SeasonPriceTemplateFilter;
import app.espai.model.EventSerial;
import app.espai.model.MailTemplate;
import app.espai.model.Season;
import app.espai.model.SeasonPriceTemplate;
import jakarta.enterprise.context.ApplicationScoped;
import jakarta.inject.Inject;
import jakarta.inject.Named;
import jakarta.transaction.Transactional;
import java.util.List;

/**
 *
 * @author rborowski
 */
@Named
@ApplicationScoped
public class SeasonManager {
  
  @Inject
  private Seasons seasons;

  @Inject
  private SeasonPriceTemplates priceTemplates;
  
  
  @Inject
  private EventSerials eventSerials;
  
  @Inject
  private MailTemplates mailTemplates;
  
  @Transactional
  public Season createFromTemplate(Season newSeason, Season template) {
    
    newSeason.setMailAccount(template.getMailAccount());
    newSeason = seasons.save(newSeason);
    
    // duplicate price templates
    SeasonPriceTemplateFilter priceFilter = new SeasonPriceTemplateFilter();
    priceFilter.setSeason(template);
    List<SeasonPriceTemplate> sourcePrices = priceTemplates.list(priceFilter).getItems();
    
    for (SeasonPriceTemplate t : sourcePrices) {
      SeasonPriceTemplate n = new SeasonPriceTemplate();
      n.setSeason(newSeason);
      n.setPriceCategory(t.getPriceCategory());
      n.setPrice(t.getPrice());
      priceTemplates.save(n);
    }
    
    // duplicate serials
    EventSerialFilter serialFilter = new EventSerialFilter();
    serialFilter.setSeason(template);
    List<EventSerial> sourceSerials = eventSerials.list(serialFilter).getItems();
    
    for (EventSerial t : sourceSerials) {
      EventSerial n = new EventSerial();
      n.setSeason(newSeason);
      n.setName(t.getName());
      n.setDescription(t.getDescription());
      eventSerials.save(n);
    }
    
    // duplicate mail templates
    MailTemplateFilter mailFilter = new MailTemplateFilter();
    mailFilter.setSeason(template);
    List<MailTemplate> sourceMails = mailTemplates.list(mailFilter).getItems();
    for (MailTemplate t : sourceMails) {
      MailTemplate n = new MailTemplate();
      n.setSeason(newSeason);
      n.setDescription(t.getDescription());
      n.setHtmlMessage(t.getHtmlMessage());
      n.setName(t.getName());
      n.setReplyTo(t.getReplyTo());
      n.setSender(t.getSender());
      n.setShortCode(t.getShortCode());
      n.setSubject(t.getSubject());
      mailTemplates.save(n);
    }
    
    return newSeason;
  }
  
}
