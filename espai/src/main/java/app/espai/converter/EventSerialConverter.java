package app.espai.converter;

import app.espai.dao.EventSerials;
import app.espai.model.EventSerial;
import jakarta.enterprise.context.ApplicationScoped;
import jakarta.faces.component.UIComponent;
import jakarta.faces.context.FacesContext;
import jakarta.faces.convert.Converter;
import jakarta.faces.convert.FacesConverter;
import jakarta.inject.Inject;
import jakarta.inject.Named;
import rocks.xprs.runtime.exceptions.ResourceNotFoundException;

/**
 *
 * @author rborowski
 */
@Named
@ApplicationScoped
@FacesConverter(forClass = EventSerial.class, managed = true)
public class EventSerialConverter implements Converter<EventSerial> {

  @Inject
  private EventSerials eventSerials;

  @Override
  public EventSerial getAsObject(FacesContext fc, UIComponent uic, String string) {
    try {
      if (string == null || !string.matches("\\d+")) {
        return null;
      }
      
      return eventSerials.get(Long.parseLong(string));
    } catch (ResourceNotFoundException ex) {
      return null;
    }
  }

  @Override
  public String getAsString(FacesContext fc, UIComponent uic, EventSerial t) {
    if (t == null) {
      return null;
    }
    return String.valueOf(((EventSerial) t).getId());
  }

}
