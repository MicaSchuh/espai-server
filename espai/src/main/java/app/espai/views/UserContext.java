package app.espai.views;

import app.espai.auth.EspaiPrincipal;
import app.espai.dao.Halls;
import app.espai.dao.Venues;
import app.espai.filter.EventFilter;
import app.espai.filter.HallFilter;
import app.espai.model.AccessRight;
import app.espai.model.Hall;
import app.espai.model.UserRole;
import app.espai.model.Venue;
import jakarta.enterprise.context.SessionScoped;
import jakarta.inject.Inject;
import jakarta.inject.Named;
import jakarta.security.enterprise.SecurityContext;
import java.io.Serializable;
import java.util.Collections;
import java.util.List;
import java.util.Set;
import java.util.stream.Collectors;

/**
 *
 * @author rborowski
 */
@Named
@SessionScoped
public class UserContext implements Serializable {

  @Inject
  private SecurityContext securityContext;

  @Inject
  private Halls halls;

  @Inject
  private Venues venues;

  public boolean isRestricted() {
    for (AccessRight a : getCurrentPrincipal().getAccessRights()) {
      if (a.getRole() == UserRole.MANAGER) {
        return false;
      }
    }
    return true;
  }

  public List<Venue> getVenues() {
    if (isRestricted()) {
      return Collections.unmodifiableList(
            getCurrentPrincipal().getAccessRights().stream()
                    .map(AccessRight::getVenue)
                    .distinct()
                    .collect(Collectors.toList()));
    } else {
      return (List<Venue>) venues.list().getItems();
    }
  }

  public EventFilter getEventFilter() {
    EventFilter filter = new EventFilter();
    if (isRestricted()) {
      List<Hall> hallList = halls.list(getHallFilter()).getItems();
      filter.setHalls(hallList);
    }
    return filter;
  }

  public HallFilter getHallFilter() {
    HallFilter filter = new HallFilter();
    if (isRestricted()) {
      filter.setVenues(getVenues());
    }
    return filter;
  }

  /**
   * @return the currentPrincipal
   */
  public EspaiPrincipal getCurrentPrincipal() {
    Set<EspaiPrincipal> principals = securityContext.getPrincipalsByType(EspaiPrincipal.class);
    if (principals.isEmpty()) {
      return null;
    }
    return (EspaiPrincipal) principals.toArray()[0];
  }

}
